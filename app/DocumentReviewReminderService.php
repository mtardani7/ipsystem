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

    public function __construct()
    {
        $this->connection = DB::connection('mysql3');
        $this->driver = $this->connection->getDriverName();
        $this->nextReviewDate = preg_replace(
            '/\b(DOCREV|REVISION_DATE|REVIEWED_AT)\b/',
            'masterlist.$1',
            DocumentReviewCycle::nextReviewDateExpression($this->driver)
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
        ];
    }

    public function send()
    {
        if (!$this->reminderTrackingAvailable) {
            throw new \RuntimeException('Annual review reminder tracking is unavailable until its additive migration has been applied.');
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
                \Log::error('Annual review reminder failed for owner '.$ownerId.' ('.get_class($e).').');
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
                    $previousCycles[$key] = $tracking->REMINDER_CYCLE;
                }
            }

            foreach ($documents as $document) {
                $cycleKey = DocumentReviewCycle::cycleKey(
                    $document->REVISION_DATE,
                    $document->REVIEWED_AT,
                    $document->DOCREV
                );
                $ownerId = (int) (isset($document->REMINDER_OWNER_ID) ? $document->REMINDER_OWNER_ID : $document->OWNER_ID);
                $documentKey = $document->DOCID."\0".$document->DOCREV."\0".($this->ownerTracking ? $ownerId : 0);
                $previousCycle = isset($previousCycles[$documentKey]) ? $previousCycles[$documentKey] : null;
                if ($cycleKey === null || ($this->reminderTrackingAvailable && $previousCycle === $cycleKey)) {
                    continue;
                }
                if ($this->multiOwnerAvailable && $this->ownerReviewsAvailable
                    && $this->connection->table('document_owner_reviews')->where('DOCID', $document->DOCID)
                        ->where('DOCREV', $document->DOCREV)->where('OWNER_ID', $ownerId)
                        ->where('CYCLE_KEY', $cycleKey)->exists()) {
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
            if ($update->update(['REMINDER_CYCLE' => $document->REMINDER_CYCLE_KEY]) === 1) {
                $claimed[] = $document;
                continue;
            }

            if ($document->PREVIOUS_REMINDER_CYCLE !== null) {
                continue;
            }

            try {
                $claim = [
                    'DOCID' => $document->DOCID,
                    'DOCREV' => $document->DOCREV,
                    'REMINDER_CYCLE' => $document->REMINDER_CYCLE_KEY,
                ];
                if ($this->ownerTracking) $claim['OWNER_ID'] = (int) $ownerId;
                $tracking->insert($claim);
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
                ->where('REMINDER_CYCLE', $document->REMINDER_CYCLE_KEY);
            if ($this->ownerTracking) $query->where('OWNER_ID', (int) $document->REMINDER_OWNER_ID);
            if (!$query->update(['REMINDER_CYCLE' => $document->PREVIOUS_REMINDER_CYCLE])) {
                \Log::error('Failed to release annual review reminder claim for document '.$document->DOCID.'.');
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
