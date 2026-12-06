<?php

namespace App;

use App\Mail\DocumentReviewReminder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Database\QueryException;

class DocumentReviewReminderService
{
    private $connection;
    private $driver;
    private $nextReviewDate;
    private $today;
    private $reminderTrackingAvailable;
    private $ownerTracking;
    private $multiOwnerAvailable;
    private $trackingTable;
    private $ownerReviewsAvailable;
    private $settings;

    public function __construct(array $settings = null)
    {
        $this->settings = DocumentReviewReminderSettings::normalize($settings ?: DocumentReviewReminderSettings::current());
        $this->connection = DB::connection('mysql3');
        $this->driver = $this->connection->getDriverName();
        $this->nextReviewDate = preg_replace(
            '/\b(DOCREV|REVISION_DATE|REVIEWED_AT)\b/',
            'masterlist.$1',
            DocumentReviewCycle::nextReviewDateExpression($this->driver, $this->settings['review_years'])
        );
        $this->today = $this->driver === 'sqlite' ? "DATE('now')" : 'CURDATE()';
        $this->multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        $this->ownerTracking = $this->multiOwnerAvailable
            && Schema::connection('mysql3')->hasTable('document_review_reminder_owner_tracking');
        $this->ownerReviewsAvailable = $this->multiOwnerAvailable;
        $this->trackingTable = $this->ownerTracking
            ? 'document_review_reminder_owner_tracking'
            : 'document_review_reminder_tracking';
        $this->reminderTrackingAvailable = $this->multiOwnerAvailable
            ? $this->ownerTracking
            : Schema::connection('mysql3')->hasTable('document_review_reminder_tracking');
    }

    public function preview()
    {
        $groups = $this->eligibleOwnerGroups();

        return [
            'documents' => $this->uniqueDocumentCount($groups),
            'owners' => count($groups),
            'without_owner' => $this->activeUnassignedCount(),
            'tracking_available' => $this->reminderTrackingAvailable,
            'settings' => $this->settings,
        ];
    }

    public function send()
    {
        if (!$this->reminderTrackingAvailable) {
            throw new \RuntimeException('Document review reminder tracking is unavailable until its additive migration has been applied.');
        }
        $groups = $this->eligibleOwnerGroups();
        $result = [
            'owners' => count($groups),
            'documents' => $this->uniqueDocumentCount($groups),
            'emails_sent' => 0,
            'failed' => 0,
            'failures' => [],
        ];

        foreach ($groups as $ownerId => $group) {
            if (!$group['email'] || !filter_var($group['email'], FILTER_VALIDATE_EMAIL)) {
                $result['failed']++;
                $result['failures'][] = $this->failureLabel($group, 'No valid email address is registered.');
                continue;
            }

            $claimedDocuments = $this->claimDocuments($ownerId, $group['documents']);
            if (!$claimedDocuments) {
                continue;
            }

            try {
                Mail::to($group['email'])->send(new DocumentReviewReminder($group, $claimedDocuments));
                $result['emails_sent']++;
            } catch (\Throwable $e) {
                $this->releaseClaims($claimedDocuments);
                $result['failed']++;
                $result['failures'][] = $this->failureLabel($group, 'Email could not be sent.');
                \Log::error('Document review reminder failed for owner '.$ownerId.' ('.get_class($e).').');
            }
        }

        return $result;
    }

    private function eligibleOwnerGroups()
    {
        $groups = [];
        $this->eligibleDocumentsQuery()->chunk(200, function ($documents) use (&$groups) {
            $previousCycles = [];
            if ($this->reminderTrackingAvailable && $documents->count()) {
                $documentIds = $documents->pluck('DOCID')->all();
                foreach ($this->connection->table($this->trackingTable)
                    ->whereIn('DOCID', $documentIds)->get() as $tracking) {
                    $key = $tracking->DOCID."\0".$tracking->DOCREV."\0".(isset($tracking->OWNER_ID) ? $tracking->OWNER_ID : 0);
                    $previousCycles[$key] = $tracking;
                }
            }

            foreach ($documents as $document) {
                $reviewCycleKey = DocumentReviewCycle::cycleKey(
                    $document->REVISION_DATE,
                    $document->REVIEWED_AT,
                    $document->DOCREV
                );
                $cycleKey = $reviewCycleKey === null
                    ? null : $reviewCycleKey.'|years:'.$this->settings['review_years'];
                $ownerId = (int) (isset($document->REMINDER_OWNER_ID) ? $document->REMINDER_OWNER_ID : $document->OWNER_ID);
                $documentKey = $document->DOCID."\0".$document->DOCREV."\0".($this->ownerTracking ? $ownerId : 0);
                $tracking = isset($previousCycles[$documentKey]) ? $previousCycles[$documentKey] : null;
                $previousCycle = $tracking ? $tracking->REMINDER_CYCLE : null;
                $sameCycle = $tracking && $previousCycle === $cycleKey;
                $reminderCount = $sameCycle ? (int) $tracking->REMINDER_COUNT : 0;
                $lastSentAt = $sameCycle ? $tracking->LAST_SENT_AT : null;
                $firstSentAt = $sameCycle ? $tracking->FIRST_SENT_AT : null;
                $today = \Carbon\Carbon::today();
                $nextReminderNumber = $reminderCount + 1;
                $daysFromFirstReminder = $this->settings['reminder_count'] > 1
                    ? (int) ceil($this->settings['reminder_window_days'] * ($nextReminderNumber - 1) / ($this->settings['reminder_count'] - 1))
                    : 0;
                $firstReminderAt = $firstSentAt ?: $lastSentAt;
                if ($cycleKey === null || ($this->reminderTrackingAvailable && $sameCycle && (
                    $reminderCount >= $this->settings['reminder_count']
                    || ($firstReminderAt && \Carbon\Carbon::parse($firstReminderAt)->startOfDay()->addDays($daysFromFirstReminder)->gt($today))
                ))) {
                    continue;
                }
                if ($this->multiOwnerAvailable && $this->ownerReviewsAvailable
                    && $this->connection->table('document_owner_reviews')->where('DOCID', $document->DOCID)
                        ->where('DOCREV', $document->DOCREV)->where('OWNER_ID', $ownerId)
                        ->where('CYCLE_KEY', $reviewCycleKey)->exists()) {
                    continue;
                }

                if (!isset($groups[$ownerId])) {
                    $groups[$ownerId] = [
                        'id' => $ownerId,
                        'name' => trim((string) $document->OWNER_NAME),
                        'email' => trim((string) $document->OWNER_EMAIL),
                        'documents' => [],
                    ];
                }
                $document->REMINDER_CYCLE_KEY = $cycleKey;
                $document->PREVIOUS_REMINDER_CYCLE = $previousCycle;
                $document->TRACKING_PREVIOUS_COUNT = $tracking ? (int) $tracking->REMINDER_COUNT : 0;
                $document->TRACKING_PREVIOUS_SENT_AT = $tracking ? $tracking->LAST_SENT_AT : null;
                $document->TRACKING_PREVIOUS_FIRST_SENT_AT = $tracking ? $tracking->FIRST_SENT_AT : null;
                $document->REVISION_LABEL = $this->revisionLabel($document->DOCREV);
                $document->REVISION_DATE_LABEL = $this->formatDate(
                    $document->EFFECTIVE_REVISION_DATE
                );
                $document->NEXT_REVIEW_DATE_LABEL = $this->formatDate($document->NEXT_REVIEW_DATE);
                $groups[$ownerId]['documents'][] = $document;
            }
        });

        return $groups;
    }

    private function eligibleDocumentsQuery()
    {
        $query = $this->connection->table('masterlist');
        if ($this->multiOwnerAvailable) {
            $query->join('document_owner_assignments as doa', function ($join) {
                $join->on('doa.DOCID', '=', 'masterlist.DOCID')->on('doa.DOCREV', '=', 'masterlist.DOCREV');
            })->join('users', 'users.id', '=', 'doa.OWNER_ID');
        } else {
            $query->join('users', 'users.id', '=', 'masterlist.OWNER_ID');
        }
        $query
            ->whereIn('masterlist.CATID', ['SOP', 'WI'])
            ->where('masterlist.DOCSTATUS', 'Active')
            ->whereRaw($this->nextReviewDate.' IS NOT NULL')
            ->whereRaw($this->nextReviewDate.' <= '.$this->today)
            ->select('masterlist.*', 'users.email as OWNER_EMAIL', 'users.name as OWNER_NAME')
            ->selectRaw(preg_replace(
                '/\b(DOCREV|REVISION_DATE|REVIEWED_AT)\b/',
                'masterlist.$1',
                DocumentReviewCycle::revisionDateExpression($this->driver)
            ).' AS EFFECTIVE_REVISION_DATE')
            ->selectRaw(($this->multiOwnerAvailable ? 'doa.OWNER_ID' : 'masterlist.OWNER_ID').' AS REMINDER_OWNER_ID')
            ->selectRaw($this->nextReviewDate.' AS NEXT_REVIEW_DATE')
            ->orderBy('REMINDER_OWNER_ID')
            ->orderBy('masterlist.DOCID')
            ->orderBy('masterlist.DOCREV');

        return $query;
    }

    private function activeUnassignedCount()
    {
        $query = $this->connection->table('masterlist')
            ->whereIn('CATID', ['SOP', 'WI'])
            ->where('DOCSTATUS', 'Active');
        if ($this->multiOwnerAvailable) {
            $query->whereRaw('NOT EXISTS (SELECT 1 FROM document_owner_assignments doa WHERE doa.DOCID = masterlist.DOCID AND doa.DOCREV = masterlist.DOCREV)');
        } else {
            $query->whereNull('OWNER_ID');
        }
        return $query->count();
    }

    private function uniqueDocumentCount(array $groups)
    {
        $documents = [];
        foreach ($groups as $group) {
            foreach ($group['documents'] as $document) {
                $documents[$document->DOCID."\0".$document->DOCREV] = true;
            }
        }
        return count($documents);
    }

    private function claimDocuments($ownerId, array $documents)
    {
        $claimed = [];
        foreach ($documents as $document) {
            $currentQuery = $this->connection->table('masterlist')
                ->where('DOCID', $document->DOCID)
                ->where('DOCREV', $document->DOCREV)
                ->whereIn('CATID', ['SOP', 'WI'])
                ->where('DOCSTATUS', 'Active')
                ->whereRaw($this->nextReviewDate.' <= '.$this->today)
                ->where(function ($current) use ($document) {
                    $this->whereSameValue($current, 'REVISION_DATE', $document->REVISION_DATE);
                    $this->whereSameValue($current, 'REVIEWED_AT', $document->REVIEWED_AT);
                });
            if ($this->multiOwnerAvailable) {
                $currentQuery->whereRaw(
                    'EXISTS (SELECT 1 FROM document_owner_assignments doa WHERE doa.DOCID = masterlist.DOCID AND doa.DOCREV = masterlist.DOCREV AND doa.OWNER_ID = ?)',
                    [$ownerId]
                );
            } else {
                $currentQuery->where('OWNER_ID', $ownerId);
            }
            $currentDocument = $currentQuery->exists();

            if (!$currentDocument) {
                continue;
            }

            $tracking = $this->connection->table($this->trackingTable);
            $update = $tracking->where('DOCID', $document->DOCID)
                ->where('DOCREV', $document->DOCREV);
            if ($this->ownerTracking) $update->where('OWNER_ID', (int) $ownerId);
            $this->whereSameValue($update, 'REMINDER_CYCLE', $document->PREVIOUS_REMINDER_CYCLE);
            $this->whereSameValue($update, 'REMINDER_COUNT', $document->TRACKING_PREVIOUS_COUNT);
            $this->whereSameValue($update, 'LAST_SENT_AT', $document->TRACKING_PREVIOUS_SENT_AT);
            $this->whereSameValue($update, 'FIRST_SENT_AT', $document->TRACKING_PREVIOUS_FIRST_SENT_AT);
            $now = \Carbon\Carbon::now()->format('Y-m-d H:i:s');
            $nextCount = $document->PREVIOUS_REMINDER_CYCLE === $document->REMINDER_CYCLE_KEY
                ? ((int) $document->TRACKING_PREVIOUS_COUNT + 1) : 1;
            $firstSentAt = $nextCount === 1
                ? $now
                : ($document->TRACKING_PREVIOUS_FIRST_SENT_AT ?: $document->TRACKING_PREVIOUS_SENT_AT);
            if ($update->update([
                'REMINDER_CYCLE' => $document->REMINDER_CYCLE_KEY,
                'REMINDER_COUNT' => $nextCount,
                'LAST_SENT_AT' => $now,
                'FIRST_SENT_AT' => $firstSentAt,
            ]) === 1) {
                $document->CLAIMED_REMINDER_COUNT = $nextCount;
                $document->CLAIMED_REMINDER_SENT_AT = $now;
                $document->CLAIMED_REMINDER_FIRST_SENT_AT = $firstSentAt;
                $claimed[] = $document;
                continue;
            }

            if ($document->PREVIOUS_REMINDER_CYCLE !== null || $document->TRACKING_PREVIOUS_COUNT !== 0) continue;
            try {
                $claim = [
                    'DOCID' => $document->DOCID,
                    'DOCREV' => $document->DOCREV,
                    'REMINDER_CYCLE' => $document->REMINDER_CYCLE_KEY,
                    'REMINDER_COUNT' => 1,
                    'LAST_SENT_AT' => $now,
                    'FIRST_SENT_AT' => $now,
                ];
                if ($this->ownerTracking) $claim['OWNER_ID'] = (int) $ownerId;
                $tracking->insert($claim);
                $document->CLAIMED_REMINDER_COUNT = 1;
                $document->CLAIMED_REMINDER_SENT_AT = $now;
                $document->CLAIMED_REMINDER_FIRST_SENT_AT = $now;
                $claimed[] = $document;
            } catch (QueryException $e) {
                if ($e->getCode() !== '23000') {
                    throw $e;
                }
            }
        }

        return $claimed;
    }

    private function releaseClaims(array $documents)
    {
        foreach ($documents as $document) {
            $query = $this->connection->table($this->trackingTable)
                ->where('DOCID', $document->DOCID)
                ->where('DOCREV', $document->DOCREV)
                ->where('REMINDER_CYCLE', $document->REMINDER_CYCLE_KEY)
                ->where('REMINDER_COUNT', $document->CLAIMED_REMINDER_COUNT)
                ->where('LAST_SENT_AT', $document->CLAIMED_REMINDER_SENT_AT)
                ->where('FIRST_SENT_AT', $document->CLAIMED_REMINDER_FIRST_SENT_AT);
            if ($this->ownerTracking) $query->where('OWNER_ID', (int) $document->REMINDER_OWNER_ID);
            if (!$query->update([
                'REMINDER_CYCLE' => $document->PREVIOUS_REMINDER_CYCLE,
                'REMINDER_COUNT' => $document->TRACKING_PREVIOUS_COUNT,
                'LAST_SENT_AT' => $document->TRACKING_PREVIOUS_SENT_AT,
                'FIRST_SENT_AT' => $document->TRACKING_PREVIOUS_FIRST_SENT_AT,
            ])) {
                \Log::error('Failed to release document review reminder claim for document '.$document->DOCID.'.');
            }
        }
    }

    private function whereSameValue($query, $column, $value)
    {
        if ($value === null) {
            $query->whereNull($column);
        } else {
            $query->where($column, $value);
        }
    }

    private function failureLabel(array $group, $reason)
    {
        return [
            'owner' => $group['name'] ?: 'User '.$group['id'],
            'email' => $group['email'] ?: 'No email address',
            'reason' => $reason,
        ];
    }

    private function revisionLabel($docrev)
    {
        if (preg_match('/^(.*?)\s*\(\d{2}[.-]\d{2}[.-]\d{4}\)$/', trim((string) $docrev), $matches)) {
            $revision = trim($matches[1]);
        } else {
            $revision = trim((string) $docrev);
        }

        return stripos($revision, 'rev') === 0 ? $revision : 'Rev '.$revision;
    }

    private function formatDate($date)
    {
        if ($date === null || $date === '') {
            return '';
        }

        return \Carbon\Carbon::parse($date)->format('d-m-Y');
    }
}
