<?php

namespace App\Http\Controllers;

use App\Division;
use App\DocumentReviewCycle;
use App\DocumentReviewReminderService;
use App\DocumentReviewReminderSettings;
use App\Masterlist;
use App\User;
use App\UserLevel;
use Auth;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class DocumentOwnerController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request)
    {
        $requiredColumns = ['OWNER_ID', 'REVISION_DATE', 'REVIEWED', 'REVIEWED_BY', 'REVIEWED_AT', 'REVIEW_NOTE'];
        $missingColumns = [];
        foreach ($requiredColumns as $column) {
            if (!Schema::connection('mysql3')->hasColumn('masterlist', $column)) {
                $missingColumns[] = $column;
            }
        }
        $multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        $requestLinksAvailable = Schema::connection('mysql3')->hasTable('document_review_request_links');
        $reminderTrackingAvailable = $multiOwnerAvailable
            ? Schema::connection('mysql3')->hasTable('document_review_reminder_owner_tracking')
            : Schema::connection('mysql3')->hasTable('document_review_reminder_tracking');

        $canManageOwner = $this->canManageOwner();
        $reminderSettings = DocumentReviewReminderSettings::current();
        if ($missingColumns) {
            return view('master.document_owner', compact('missingColumns', 'canManageOwner', 'reminderTrackingAvailable', 'multiOwnerAvailable', 'reminderSettings'));
        }

        $currentUserId = Auth::user()->id;
        $divisions = Division::orderBy('DIVID')->get();
        $ownerUsers = $canManageOwner ? User::orderBy('username')->get() : collect();
        $category = strtoupper((string) $request->input('category', 'ALL'));
        if (!in_array($category, ['ALL', 'SOP', 'WI'], true)) {
            $category = 'ALL';
        }
        $division = (string) $request->input('division', '');
        $owner = (string) $request->input('owner', '');
        $status = strtoupper((string) $request->input('status', 'ALL'));
        if (!in_array($status, ['ALL', 'NOT_ASSIGNED', 'NOT_SET', 'NOT_DUE', 'OK', 'NOK', 'NEEDS_REVIEW'], true)) {
            $status = 'ALL';
        }
        $documentStatus = strtoupper((string) $request->input('document_status', 'ACTIVE'));
        if (!in_array($documentStatus, ['ALL', 'ACTIVE', 'OBSOLETE'], true)) {
            $documentStatus = 'ACTIVE';
        }
        $needReview = $request->input('need_review') === '1';
        $myDocuments = $canManageOwner && $request->input('my_documents') === '1';
        $search = trim((string) $request->input('search', ''));
        $hasActiveFilters = $division !== '' || $category !== 'ALL' || $owner !== ''
            || $status !== 'ALL' || $documentStatus !== 'ACTIVE' || $needReview || $myDocuments || $search !== '';

        $documentScope = Masterlist::whereIn('CATID', ['SOP', 'WI']);
        if (!$canManageOwner) {
            $this->whereAssignedOwner($documentScope, $currentUserId, $multiOwnerAvailable);
        } elseif ($myDocuments) {
            $this->whereAssignedOwner($documentScope, $currentUserId, $multiOwnerAvailable);
        }

        $query = (clone $documentScope)->with('owner');
        if ($division !== '') {
            $query->where('DIVID', $division);
        }
        if ($category !== 'ALL') {
            $query->where('CATID', $category);
        }
        if ($documentStatus !== 'ALL') {
            $query->where('DOCSTATUS', $documentStatus === 'ACTIVE' ? 'Active' : 'Obsolete');
        }
        if ($owner === 'unassigned') {
            if ($multiOwnerAvailable) {
                $query->whereRaw('NOT '.$this->assignmentExistsExpression());
            } else {
                $query->whereNull('OWNER_ID');
            }
        } elseif ($owner !== '' && ctype_digit($owner)) {
            $this->whereAssignedOwner($query, (int) $owner, $multiOwnerAvailable);
        }
        if ($search !== '') {
            $query->where(function ($searchQuery) use ($search) {
                $searchQuery->where('DOCID', 'like', '%'.$search.'%')
                    ->orWhere('DOCDESC', 'like', '%'.$search.'%');
            });
        }

        $summaryQuery = clone $documentScope;
        $activeQuery = clone $summaryQuery;
        $activeQuery->where('DOCSTATUS', 'Active');
        $reviewDueQuery = clone $activeQuery;
        $reviewDueQuery->where(function ($assigned) use ($multiOwnerAvailable) {
            if ($multiOwnerAvailable) {
                $assigned->whereRaw($this->assignmentExistsExpression());
            } else {
                $assigned->whereNotNull('OWNER_ID');
            }
        })
            ->whereRaw($this->annualReviewDueExpression());
        $summary = [
            'active' => (clone $activeQuery)->count(),
            'without_owner' => $multiOwnerAvailable
                ? (clone $activeQuery)->whereRaw('NOT '.$this->assignmentExistsExpression())->count()
                : (clone $activeQuery)->whereNull('OWNER_ID')->count(),
            'review_needed' => (clone $reviewDueQuery)->count(),
            'review_completed' => (clone $summaryQuery)->whereIn('REVIEWED', ['OK', 'NOK'])
                ->whereRaw(DocumentReviewCycle::reviewedForCurrentRevisionExpression(DB::connection('mysql3')->getDriverName()))->count(),
        ];

        $documentsQuery = clone $query;
        if ($status === 'NOT_ASSIGNED') {
            if ($multiOwnerAvailable) {
                $documentsQuery->whereRaw('NOT '.$this->assignmentExistsExpression());
            } else {
                $documentsQuery->whereNull('OWNER_ID');
            }
        } elseif ($status === 'NOT_SET') {
            $documentsQuery->whereRaw('('.DocumentReviewCycle::revisionDateExpression(DB::connection('mysql3')->getDriverName()).') IS NULL')
                ->whereNull('REVIEWED_AT');
        } elseif ($status === 'NOT_DUE') {
            $documentsQuery->whereRaw('('.$this->nextReviewDateExpression().') IS NOT NULL')
                ->whereRaw('('.$this->nextReviewDateExpression().') > '.($this->isSqlite() ? "DATE('now')" : 'CURDATE()'));
        } elseif (in_array($status, ['OK', 'NOK'], true)) {
            $documentsQuery->where('REVIEWED', $status)
                ->whereRaw(DocumentReviewCycle::reviewedForCurrentRevisionExpression(DB::connection('mysql3')->getDriverName()))
                ->whereRaw('('.$this->nextReviewDateExpression().') > '.($this->isSqlite() ? "DATE('now')" : 'CURDATE()'));
        } elseif ($status === 'NEEDS_REVIEW') {
            $documentsQuery->where('DOCSTATUS', 'Active')
                ->where(function ($assigned) use ($multiOwnerAvailable) {
                    if ($multiOwnerAvailable) {
                        $assigned->whereRaw($this->assignmentExistsExpression());
                    } else {
                        $assigned->whereNotNull('OWNER_ID');
                    }
                })
                ->whereRaw($this->annualReviewDueExpression());
        }
        if ($needReview) {
            $documentsQuery->where('DOCSTATUS', 'Active')
                ->where(function ($assigned) use ($multiOwnerAvailable) {
                    if ($multiOwnerAvailable) {
                        $assigned->whereRaw($this->assignmentExistsExpression());
                    } else {
                        $assigned->whereNotNull('OWNER_ID');
                    }
                })
                ->whereRaw($this->annualReviewDueExpression());
        }

        $documents = $documentsQuery
            ->select('masterlist.*')
            ->selectRaw(
                'CASE WHEN DOCSTATUS = ? AND '.($multiOwnerAvailable
                    ? 'EXISTS (SELECT 1 FROM document_owner_assignments doa WHERE doa.DOCID = masterlist.DOCID AND doa.DOCREV = masterlist.DOCREV)'
                    : 'OWNER_ID IS NOT NULL').' AND '.$this->annualReviewDueExpression().' THEN 1 ELSE 0 END AS ANNUAL_REVIEW_DUE',
                ['Active']
            )
            ->selectRaw($this->nextReviewDateExpression().' AS NEXT_REVIEW_DATE')
            ->selectRaw(DocumentReviewCycle::revisionDateExpression(DB::connection('mysql3')->getDriverName()).' AS EFFECTIVE_REVISION_DATE')
            ->selectRaw(DocumentReviewCycle::reviewedForCurrentRevisionExpression(DB::connection('mysql3')->getDriverName()).' AS REVIEWED_FOR_CURRENT_REVISION')
            ->orderBy('DIVID')->orderBy('CATID')->orderBy('DOCID')->orderBy('DOCREV')
            ->paginate(25, ['*'], 'documents_page')
            ->appends($request->query());

        $this->attachOwnerReviewData($documents, $multiOwnerAvailable, $requestLinksAvailable);

        if ($canManageOwner) {
            $ownerOptions = $ownerUsers;
        } else {
            $ownerOptions = collect();
            $owner = '';
        }

        return view('master.document_owner', compact(
            'missingColumns', 'canManageOwner', 'currentUserId', 'divisions', 'ownerUsers', 'ownerOptions',
            'category', 'division', 'owner', 'status', 'documentStatus', 'needReview', 'search', 'summary', 'documents',
            'myDocuments', 'hasActiveFilters', 'reminderTrackingAvailable', 'multiOwnerAvailable', 'requestLinksAvailable', 'reminderSettings'
        ));
    }

    public function createNokRequest(Request $request)
    {
        $docid = $request->input('document_id');
        $docrev = $request->input('document_revision');
        if (!is_string($docid) || $docid === '' || !is_string($docrev) || $docrev === '') {
            abort(422, 'A valid document and revision are required.');
        }
        if (!Schema::connection('mysql3')->hasTable('document_review_request_links')) {
            abort(503, 'Apply the additive request-link migration before creating a revision request.');
        }

        $document = Masterlist::where('DOCID', $docid)->where('DOCREV', $docrev)
            ->whereIn('CATID', ['SOP', 'WI'])->where('DOCSTATUS', 'Active')->first();
        $ownerId = (int) Auth::user()->id;
        $multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        if (!$document || $document->REVIEWED !== 'NOK'
            || !DocumentReviewCycle::hasCurrentReview($document->REVISION_DATE, $document->REVIEWED_AT, $document->DOCREV)
            || !$this->isAssignedOwner($document, $ownerId, $multiOwnerAvailable)) {
            abort(403, 'Only an assigned owner can create a revision request for a current NOK document.');
        }

        $cycleKey = DocumentReviewCycle::cycleKey($document->REVISION_DATE, $document->REVIEWED_AT, $document->DOCREV);
        if ($multiOwnerAvailable) {
            $finalReview = DB::connection('mysql3')->table('document_owner_reviews')
                ->where('DOCID', $docid)->where('DOCREV', $docrev)
                ->where('OWNER_ID', $document->REVIEWED_BY)
                ->where('REVIEWED_AT', '<=', $document->REVIEWED_AT)
                ->orderBy('REVIEWED_AT', 'desc')->first();
            if ($finalReview) {
                $cycleKey = $finalReview->CYCLE_KEY;
            } else {
                // Older single-owner reviews predate per-owner review history rows.
                $cycleKey = DocumentReviewCycle::cycleKey($document->REVISION_DATE, $document->REVIEWED_AT, $document->DOCREV);
                if ($cycleKey === null) {
                    abort(409, 'The NOK review cycle could not be verified.');
                }
            }
            $this->requireAllOwnersReviewed($docid, $docrev, $cycleKey);
        } elseif ((int) $document->REVIEWED_BY !== $ownerId) {
            abort(403, 'Only the owner who submitted NOK can create the request.');
        }

        $existingLink = DB::connection('mysql3')->table('document_review_request_links')
            ->where('DOCID', $docid)->where('DOCREV', $docrev)->where('CYCLE_KEY', $cycleKey)->first();
        if ($existingLink) {
            if ($existingLink->REQUEST_ID) {
                $existingRequest = DB::connection('mysql3')->table('tbl_request')->where('id', $existingLink->REQUEST_ID)->first();
                if ($existingRequest && $existingRequest->form_saved === 'yes') {
                    return redirect('/history_req_view/'.$existingLink->REQUEST_ID);
                }
                return redirect()->route('document_owner.request.draft', ['id' => $existingLink->REQUEST_ID]);
            }
        } else {
            try {
                DB::connection('mysql3')->table('document_review_request_links')->insert([
                    'DOCID' => $docid, 'DOCREV' => $docrev, 'CYCLE_KEY' => $cycleKey,
                    'REQUEST_ID' => null, 'CREATED_BY' => $ownerId, 'created_at' => date('Y-m-d H:i:s'),
                ]);
            } catch (\Exception $e) {
                $existingLink = DB::connection('mysql3')->table('document_review_request_links')
                    ->where('DOCID', $docid)->where('DOCREV', $docrev)->where('CYCLE_KEY', $cycleKey)->first();
                if (!$existingLink) {
                    throw $e;
                }
                if ($existingLink->REQUEST_ID) {
                    $existingRequest = DB::connection('mysql3')->table('tbl_request')->where('id', $existingLink->REQUEST_ID)->first();
                    if ($existingRequest && $existingRequest->form_saved === 'yes') {
                        return redirect('/history_req_view/'.$existingLink->REQUEST_ID);
                    }
                    return redirect()->route('document_owner.request.draft', ['id' => $existingLink->REQUEST_ID]);
                }
            }
        }

        session()->put('document_review_request_context', [
            'document_id' => $document->DOCID,
            'document_revision' => $document->DOCREV,
            'owner_id' => $ownerId,
            'cycle_key' => $cycleKey,
        ]);
        session()->flash('document_review_notice', 'Buat satu request revisi untuk dokumen '.$document->DOCID.' revisi '.$document->DOCREV.'.');

        return redirect()->route('create_req');
    }

    public function resumeNokRequestDraft($requestId)
    {
        $link = DB::connection('mysql3')->table('document_review_request_links')
            ->where('REQUEST_ID', $requestId)->first();
        if (!$link) {
            abort(404, 'Draft request tidak ditemukan.');
        }

        $requestRow = DB::connection('mysql3')->table('tbl_request')->where('id', $requestId)->first();
        if (!$requestRow) {
            abort(404, 'Data request tidak ditemukan.');
        }

        $document = Masterlist::where('DOCID', $link->DOCID)->where('DOCREV', $link->DOCREV)
            ->whereIn('CATID', ['SOP', 'WI'])->where('DOCSTATUS', 'Active')->first();
        $ownerId = (int) Auth::user()->id;
        $multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        if (!$document || $document->REVIEWED !== 'NOK'
            || !DocumentReviewCycle::hasCurrentReview($document->REVISION_DATE, $document->REVIEWED_AT, $document->DOCREV)
            || !$this->isAssignedOwner($document, $ownerId, $multiOwnerAvailable)) {
            abort(403, 'Hanya owner dokumen pada siklus review ini yang dapat melanjutkan draft.');
        }
        if ($multiOwnerAvailable) {
            $this->requireAllOwnersReviewed($link->DOCID, $link->DOCREV, $link->CYCLE_KEY);
        }
        if ($requestRow->form_saved === 'yes') {
            return redirect('/history_req_view/'.$requestId);
        }

        $formViews = [
            'form_p4-no7' => 'form_p4-no7',
            'form_p4-no8' => 'form_p4-no8',
            'form_p4-no9' => 'form_p4-no9',
            'form_change-folder' => 'form_change-folder',
            'form_it-01' => 'form_it-01',
        ];
        if (!isset($formViews[$requestRow->type])) {
            abort(409, 'Jenis draft request ini tidak dapat dilanjutkan dari Document Review.');
        }

        session()->put('document_review_request_context', [
            'document_id' => $link->DOCID,
            'document_revision' => $link->DOCREV,
            'owner_id' => $ownerId,
            'cycle_key' => $link->CYCLE_KEY,
        ]);

        return view('request.'.$formViews[$requestRow->type], [
            'reqby' => $requestRow->reqby,
            'reqplant' => $requestRow->plant,
            'reqdept' => $requestRow->dept,
            'reqtype' => $requestRow->type,
            'request_id' => $requestRow->id,
        ]);
    }

    private function requireAllOwnersReviewed($docid, $docrev, $cycleKey)
    {
        $assignments = DB::connection('mysql3')->table('document_owner_assignments')
            ->where('DOCID', $docid)->where('DOCREV', $docrev)->get(['OWNER_ID']);
        $ownerIds = [];
        foreach ($assignments as $assignment) {
            $ownerIds[(int) $assignment->OWNER_ID] = true;
        }
        if (!count($ownerIds)) {
            abort(409, 'Dokumen belum memiliki owner untuk siklus review ini.');
        }

        $reviews = DB::connection('mysql3')->table('document_owner_reviews')
            ->where('DOCID', $docid)->where('DOCREV', $docrev)->where('CYCLE_KEY', $cycleKey)
            ->whereIn('OWNER_ID', array_keys($ownerIds))->get(['OWNER_ID', 'REVIEWED']);
        $reviewedOwners = [];
        foreach ($reviews as $review) {
            $reviewedOwners[(int) $review->OWNER_ID] = true;
        }
        if (count($reviewedOwners) !== count($ownerIds)) {
            abort(409, 'Semua Document Owner harus menyelesaikan review sebelum request revisi dapat dibuat.');
        }
        foreach ($reviews as $review) {
            if ($review->REVIEWED === 'NOK') {
                return;
            }
        }
        abort(409, 'Request revisi hanya tersedia jika hasil akhir review adalah NOK.');
    }

    public function previewReminders(Request $request)
    {
        $this->authorizeReminderSending();
        $validator = Validator::make($request->all(), [
            'review_years' => 'required|integer|min:1|max:10',
            'reminder_count' => 'required|integer|min:1|max:15',
            'reminder_window_days' => 'required|integer|min:1|max:90',
        ]);
        if ($validator->fails()) {
            return response()->json(['message' => $validator->errors()->first()], 422);
        }
        $settings = DocumentReviewReminderSettings::normalize($validator->getData());
        if ((int) $settings['reminder_count'] > (int) $settings['reminder_window_days'] + 1) {
            return response()->json(['message' => 'Reminder count must fit inside the selected reminder window.'], 422);
        }

        return response()->json((new DocumentReviewReminderService($settings))->preview());
    }

    public function sendReminders(Request $request)
    {
        $this->authorizeReminderSending();
        $this->requireReminderTracking();
        $validator = Validator::make($request->all(), [
            'review_years' => 'required|integer|min:1|max:10',
            'reminder_count' => 'required|integer|min:1|max:15',
            'reminder_window_days' => 'required|integer|min:1|max:90',
        ]);
        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }
        $settings = DocumentReviewReminderSettings::normalize($validator->getData());
        if ((int) $settings['reminder_count'] > (int) $settings['reminder_window_days'] + 1) {
            return back()->withErrors(['reminder_count' => 'Reminder count must fit inside the selected reminder window.'])->withInput();
        }
        $settings = DocumentReviewReminderSettings::save($settings);

        $result = (new DocumentReviewReminderService($settings))->send();

        return redirect()->route('document_owner')->with('reminder_result', $result);
    }

    private function authorizeReminderSending()
    {
        if (!$this->canManageOwner()) {
            abort(403, 'Only superusers may send document review reminders.');
        }
    }

    private function requireReminderTracking()
    {
        $multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        $trackingTable = $multiOwnerAvailable
            ? 'document_review_reminder_owner_tracking'
            : 'document_review_reminder_tracking';
        if (!Schema::connection('mysql3')->hasTable($trackingTable)) {
            abort(503, 'Document review reminder tracking is unavailable until its additive migration has been applied.');
        }
    }

    private function whereAssignedOwner($query, $ownerId, $multiOwnerAvailable)
    {
        if ($multiOwnerAvailable) {
            $query->whereRaw($this->assignmentExistsExpression('doa.OWNER_ID = ?'), [$ownerId]);
        } else {
            $query->where('OWNER_ID', $ownerId);
        }
        return $query;
    }

    private function assignmentExistsExpression($extraCondition = null)
    {
        $condition = 'doa.DOCID = masterlist.DOCID AND doa.DOCREV = masterlist.DOCREV';
        if ($extraCondition) {
            $condition .= ' AND '.$extraCondition;
        }

        return 'EXISTS (SELECT 1 FROM document_owner_assignments doa WHERE '.$condition.')';
    }

    private function attachOwnerReviewData($documents, $multiOwnerAvailable, $requestLinksAvailable)
    {
        $ownerRows = [];
        $reviewRows = [];
        $requestRows = [];
        if ($multiOwnerAvailable && $documents->count()) {
            $ids = $documents->pluck('DOCID')->unique()->all();
            $identities = [];
            foreach ($documents as $document) {
                $identities[$document->DOCID."\0".$document->DOCREV] = true;
            }
            $assignments = DB::connection('mysql3')->table('document_owner_assignments as doa')
                ->leftJoin('users', 'users.id', '=', 'doa.OWNER_ID')
                ->whereIn('doa.DOCID', $ids)->orderBy('users.username')->get([
                    'doa.DOCID', 'doa.DOCREV', 'doa.OWNER_ID', 'users.name', 'users.username',
                ]);
            foreach ($assignments as $assignment) {
                $key = $assignment->DOCID."\0".$assignment->DOCREV;
                if (isset($identities[$key])) {
                    $ownerRows[$key][] = $assignment;
                }
            }
            $reviews = DB::connection('mysql3')->table('document_owner_reviews')
                ->whereIn('DOCID', $ids)->get();
            foreach ($reviews as $review) {
                $key = $review->DOCID."\0".$review->DOCREV;
                if (isset($identities[$key])) {
                    $reviewRows[$key][] = $review;
                }
            }
        }
        if ($requestLinksAvailable && $documents->count()) {
            $ids = $documents->pluck('DOCID')->unique()->all();
            $links = DB::connection('mysql3')->table('document_review_request_links as links')
                ->leftJoin('tbl_request as requests', 'requests.id', '=', 'links.REQUEST_ID')
                ->whereIn('links.DOCID', $ids)->get([
                    'links.DOCID', 'links.DOCREV', 'links.CYCLE_KEY', 'links.REQUEST_ID',
                    'links.CREATED_BY', 'requests.form_saved as REQUEST_FORM_SAVED',
                ]);
            foreach ($links as $link) {
                $requestRows[$link->DOCID."\0".$link->DOCREV."\0".$link->CYCLE_KEY] = $link;
            }
        }

        foreach ($documents as $document) {
            $key = $document->DOCID."\0".$document->DOCREV;
            $owners = isset($ownerRows[$key]) ? $ownerRows[$key] : [];
            if (!$multiOwnerAvailable && $document->OWNER_ID !== null) {
                $legacyOwner = $document->owner;
                $owners = [$legacyOwner ?: (object) [
                    'OWNER_ID' => $document->OWNER_ID, 'name' => 'User '.$document->OWNER_ID,
                    'username' => '',
                ]];
            }
            $cycleKey = DocumentReviewCycle::cycleKey($document->REVISION_DATE, $document->REVIEWED_AT, $document->DOCREV);
            if (!$document->ANNUAL_REVIEW_DUE && $document->REVIEWED_FOR_CURRENT_REVISION
                && $document->REVIEWED_BY && $document->REVIEWED_AT) {
                $latestFinalReviewAt = null;
                foreach (isset($reviewRows[$key]) ? $reviewRows[$key] : [] as $finalReview) {
                    if ((int) $finalReview->OWNER_ID === (int) $document->REVIEWED_BY
                        && strtotime($finalReview->REVIEWED_AT) <= strtotime($document->REVIEWED_AT)
                        && ($latestFinalReviewAt === null || strtotime($finalReview->REVIEWED_AT) > $latestFinalReviewAt)) {
                        $cycleKey = $finalReview->CYCLE_KEY;
                        $latestFinalReviewAt = strtotime($finalReview->REVIEWED_AT);
                    }
                }
            }
            $responses = [];
            foreach (isset($reviewRows[$key]) ? $reviewRows[$key] : [] as $review) {
                if ($cycleKey !== null && $review->CYCLE_KEY === $cycleKey) {
                    $responses[(int) $review->OWNER_ID] = $review;
                }
            }
            $assignedIds = [];
            $names = [];
            foreach ($owners as $ownerRow) {
                $ownerId = isset($ownerRow->OWNER_ID) ? (int) $ownerRow->OWNER_ID : (int) $ownerRow->id;
                $assignedIds[] = $ownerId;
                $names[] = trim((string) (isset($ownerRow->name) ? $ownerRow->name : ''))
                    ?: (isset($ownerRow->username) ? $ownerRow->username : 'User '.$ownerId);
            }
            if (!count($responses) && $document->REVIEWED_FOR_CURRENT_REVISION && $document->REVIEWED_AT
                && in_array($document->REVIEWED, ['OK', 'NOK'], true)) {
                foreach ($assignedIds as $assignedOwnerId) {
                    if ($document->REVIEWED === 'OK' || $assignedOwnerId === (int) $document->REVIEWED_BY) {
                        $responses[$assignedOwnerId] = (object) [
                            'OWNER_ID' => $assignedOwnerId,
                            'REVIEWED' => $document->REVIEWED,
                            'REVIEWED_AT' => $document->REVIEWED_AT,
                            'REVIEW_NOTE' => $document->REVIEW_NOTE,
                        ];
                    }
                }
            }
            $document->ASSIGNED_OWNER_IDS = $assignedIds;
            $document->ASSIGNED_OWNER_NAMES = $names;
            $document->OWNER_RESPONSES = $responses;
            $reviewedAssignedCount = 0;
            $hasNokReview = false;
            foreach ($assignedIds as $assignedOwnerId) {
                if (isset($responses[$assignedOwnerId])) {
                    $reviewedAssignedCount++;
                    if ($responses[$assignedOwnerId]->REVIEWED === 'NOK') $hasNokReview = true;
                }
            }
            $document->ALL_OWNERS_REVIEWED = count($assignedIds) > 0 && $reviewedAssignedCount === count($assignedIds);
            $requestLink = $requestLinksAvailable && $cycleKey !== null
                && isset($requestRows[$key."\0".$cycleKey]) ? $requestRows[$key."\0".$cycleKey] : null;
            $document->REVIEW_REQUEST_ID = $requestLink ? $requestLink->REQUEST_ID : null;
            $document->REVIEW_REQUEST_CREATED_BY = $requestLink ? (int) $requestLink->CREATED_BY : null;
            $document->REVIEW_REQUEST_SAVED = $requestLink && $requestLink->REQUEST_FORM_SAVED === 'yes';
            $document->MY_REVIEW = isset($responses[(int) Auth::user()->id]) ? $responses[(int) Auth::user()->id] : null;
            $document->REVIEW_PROGRESS = $reviewedAssignedCount.'/'.count($assignedIds);
            if ($document->REVIEWED === 'NOK' && $document->REVIEWED_AT && $document->REVIEWED_FOR_CURRENT_REVISION
                && !$document->ALL_OWNERS_REVIEWED) {
                $document->FINAL_REVIEW_STATUS = 'PENDING';
            } elseif ($document->REVIEWED === 'NOK' && $document->REVIEWED_AT && $document->REVIEWED_FOR_CURRENT_REVISION) {
                $document->FINAL_REVIEW_STATUS = 'NOK';
            } elseif ($document->ANNUAL_REVIEW_DUE && count($responses) > 0) {
                $document->FINAL_REVIEW_STATUS = $document->ALL_OWNERS_REVIEWED
                    ? ($hasNokReview ? 'NOK' : 'OK') : 'PENDING';
            } elseif (($document->REVIEWED === 'OK' || $document->REVIEWED === 'NOK')
                && $document->REVIEWED_FOR_CURRENT_REVISION) {
                $document->FINAL_REVIEW_STATUS = $document->REVIEWED;
            } elseif ($document->ANNUAL_REVIEW_DUE) {
                $document->FINAL_REVIEW_STATUS = 'NEEDS REVIEW';
            } else {
                $document->FINAL_REVIEW_STATUS = 'NOT DUE';
            }
        }
    }

    public function bulkUpdate(Request $request)
    {
        if (!$this->canManageOwner()) {
            abort(403, 'Only superusers may manage SOP/WI owners.');
        }

        $action = $request->input('bulk_action');
        try {
            $documents = $this->selectedDocuments($request->input('selected_documents'));

            if ($action === 'owner') {
                $this->validateOwnerDocumentSelection($documents);
                $ownerIds = $this->validatedOwnerIds($request->input('owner_ids', $request->input('owner_id')));
                $this->updateOwnerDocuments($documents, $ownerIds);
                return redirect()->back()->with('success', count($documents).' documents updated successfully.');
            }

            throw new \InvalidArgumentException('The requested bulk action is invalid.');
        } catch (\InvalidArgumentException $e) {
            if ($action === 'owner') {
                return redirect()->back()->with('data', 'Owner update failed. No documents were changed.');
            }
            return redirect()->back()->with('data', $e->getMessage())->withInput();
        } catch (\Exception $e) {
            if ($action === 'owner') {
                \Log::error('Bulk document owner update failed: '.$e->getMessage());
                return redirect()->back()->with('data', 'Owner update failed. Please verify document owners before retrying.');
            }
            return redirect()->back()->with('data', $e->getMessage());
        }
    }

    public function updateOwner(Request $request)
    {
        if (!$this->canManageOwner()) {
            abort(403, 'Only superusers may manage SOP/WI owners.');
        }

        try {
            $documents = $this->selectedDocuments([
                base64_encode(json_encode([
                    $request->input('document_id'),
                    $request->input('document_revision'),
                ])),
            ]);
            $ownerIds = $this->validatedOwnerIds($request->input('owner_ids', $request->input('owner_id')));
            $this->validateOwnerDocumentSelection($documents);
            $this->updateOwnerDocuments($documents, $ownerIds);

            if ($request->expectsJson()) {
                $owners = count($ownerIds) ? User::whereIn('id', $ownerIds)->get(['id', 'username', 'name']) : collect();
                $firstOwner = $owners->first();
                return response()->json([
                    'message' => 'Owner updated successfully.',
                    'owner_ids' => $ownerIds,
                    'owner_names' => $owners->map(function ($owner) { return $owner->name ?: $owner->username; })->values(),
                    'owner_id' => count($ownerIds) ? $ownerIds[0] : null,
                    'owner_name' => $firstOwner ? ($firstOwner->name ?: $firstOwner->username) : null,
                ]);
            }
            return redirect()->back()->with('success', 'Document owner updated successfully.');
        } catch (\InvalidArgumentException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Owner update failed. No documents were changed.'], 422);
            }
            return redirect()->back()->with('data', 'Owner update failed. No documents were changed.');
        } catch (\Exception $e) {
            \Log::error('Single document owner update failed: '.$e->getMessage());
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Owner update failed. Please verify the document owner before retrying.'], 500);
            }
            return redirect()->back()->with('data', 'Owner update failed. Please verify the document owner before retrying.');
        }
    }

    public function submitReview(Request $request)
    {
        $docid = $request->input('document_id');
        $docrev = $request->input('document_revision');
        $reviewStatusInput = $request->input('review_status');
        $reviewStatus = is_string($reviewStatusInput) ? strtoupper(trim($reviewStatusInput)) : '';
        $reviewNote = $request->input('review_note', '');

        if (!is_string($docid) || $docid === '' || !is_string($docrev) || $docrev === ''
            || !in_array($reviewStatus, ['OK', 'NOK'], true) || !is_string($reviewNote)
            || ($reviewStatus === 'NOK' && trim($reviewNote) === '')) {
            return response()->json(['message' => 'Enter a valid review result and note.'], 422);
        }

        $document = Masterlist::where('DOCID', $docid)
            ->where('DOCREV', $docrev)
            ->first();

        if (!$document) {
            abort(404, 'Document not found.');
        }

        if (!in_array($document->CATID, ['SOP', 'WI'], true) || $document->DOCSTATUS !== 'Active') {
            abort(403, 'Only active SOP/WI documents can be reviewed.');
        }
        $multiOwnerAvailable = Schema::connection('mysql3')->hasTable('document_owner_assignments')
            && Schema::connection('mysql3')->hasTable('document_owner_reviews');
        if (!$this->isAssignedOwner($document, Auth::user()->id, $multiOwnerAvailable)) {
            abort(403, 'Only the assigned Document Owner may review this document.');
        }
        try {
            if (!DocumentReviewCycle::isDue($document->REVISION_DATE, $document->REVIEWED_AT, null, $document->DOCREV)) {
                return response()->json(['message' => 'Document is not yet due for review.'], 422);
            }
        } catch (\Exception $e) {
            return response()->json(['message' => 'The document review cycle contains an invalid date.'], 422);
        }

        if ($multiOwnerAvailable) {
            return $this->submitMultiOwnerReview($document, $reviewStatus, trim($reviewNote));
        }

        $reviewUpdate = DB::connection('mysql3')->table('masterlist')
            ->where('DOCID', $docid)
            ->where('DOCREV', $docrev)
            ->whereIn('CATID', ['SOP', 'WI'])
            ->where('DOCSTATUS', 'Active')
            ->where('OWNER_ID', Auth::user()->id)
            ->whereRaw($this->annualReviewDueExpression());
        if ($document->REVISION_DATE !== null) {
            $reviewUpdate->where('REVISION_DATE', $document->REVISION_DATE);
        } else {
            $reviewUpdate->whereNull('REVISION_DATE');
        }
        if ($document->REVIEWED_AT === null) {
            $reviewUpdate->whereNull('REVIEWED_AT');
        } else {
            $reviewUpdate->where('REVIEWED_AT', $document->REVIEWED_AT);
        }
        $updated = $reviewUpdate->update([
            'REVIEWED' => $reviewStatus,
            'REVIEWED_BY' => Auth::user()->id,
            'REVIEWED_AT' => DB::raw('CURRENT_TIMESTAMP'),
            'REVIEW_NOTE' => trim($reviewNote) === '' ? null : trim($reviewNote),
        ]);

        if ($updated === 0) {
            return response()->json(['message' => 'The document changed before the review could be saved. Please reload and try again.'], 409);
        }

        $response = ['message' => $reviewStatus === 'NOK'
            ? 'Review tersimpan dengan hasil NOK. Gunakan tombol Buat Request Revisi jika tindak lanjut diperlukan.'
            : 'Document reviewed successfully.'];

        return response()->json($response);
    }

    private function submitMultiOwnerReview($document, $reviewStatus, $reviewNote)
    {
        $ownerId = (int) Auth::user()->id;
        $finalStatus = null;
        $cycleKey = null;
        DB::connection('mysql3')->transaction(function () use ($document, $ownerId, $reviewStatus, $reviewNote, &$finalStatus, &$cycleKey) {
            $current = Masterlist::where('DOCID', $document->DOCID)->where('DOCREV', $document->DOCREV)
                ->whereIn('CATID', ['SOP', 'WI'])->where('DOCSTATUS', 'Active')->lockForUpdate()->first();
            if (!$current || !$this->isAssignedOwner($current, $ownerId, true)
                || !DocumentReviewCycle::isDue($current->REVISION_DATE, $current->REVIEWED_AT, null, $current->DOCREV)) {
                abort(409, 'The document is no longer assigned to you or due for review. Reload and try again.');
            }

            $cycleKey = DocumentReviewCycle::cycleKey($current->REVISION_DATE, $current->REVIEWED_AT, $current->DOCREV);
            $reviewTable = DB::connection('mysql3')->table('document_owner_reviews');
            if ($reviewTable->where('DOCID', $current->DOCID)->where('DOCREV', $current->DOCREV)
                ->where('OWNER_ID', $ownerId)->where('CYCLE_KEY', $cycleKey)->exists()) {
                abort(422, 'You have already reviewed this document in the current review cycle.');
            }

            $reviewTable->insert([
                'DOCID' => $current->DOCID, 'DOCREV' => $current->DOCREV,
                'OWNER_ID' => $ownerId, 'CYCLE_KEY' => $cycleKey, 'REVIEWED' => $reviewStatus,
                'REVIEWED_AT' => DB::raw('CURRENT_TIMESTAMP'),
                'REVIEW_NOTE' => $reviewNote === '' ? null : $reviewNote,
            ]);

            $assignedOwnerRows = DB::connection('mysql3')->table('document_owner_assignments')
                ->where('DOCID', $current->DOCID)->where('DOCREV', $current->DOCREV)->get(['OWNER_ID']);
            $assignedOwnerIds = [];
            foreach ($assignedOwnerRows as $assignedOwnerRow) $assignedOwnerIds[] = (int) $assignedOwnerRow->OWNER_ID;
            $cycleReviews = DB::connection('mysql3')->table('document_owner_reviews')
                ->where('DOCID', $current->DOCID)->where('DOCREV', $current->DOCREV)
                ->where('CYCLE_KEY', $cycleKey)->whereIn('OWNER_ID', $assignedOwnerIds)->get();

            $hasNok = false;
            foreach ($cycleReviews as $cycleReview) {
                if ($cycleReview->REVIEWED === 'NOK') {
                    $hasNok = true;
                    break;
                }
            }
            $allOwnersResponded = count($assignedOwnerIds) > 0 && count($cycleReviews) >= count($assignedOwnerIds);
            if ($allOwnersResponded) {
                $finalStatus = $hasNok ? 'NOK' : 'OK';
                $notes = [];
                foreach ($cycleReviews as $cycleReview) {
                    if ($cycleReview->REVIEW_NOTE) {
                        $reviewer = User::find($cycleReview->OWNER_ID);
                        $notes[] = ($reviewer ? ($reviewer->name ?: $reviewer->username) : 'Owner '.$cycleReview->OWNER_ID)
                            .' ('.$cycleReview->REVIEWED.'): '.$cycleReview->REVIEW_NOTE;
                    }
                }
                DB::connection('mysql3')->table('masterlist')->where('DOCID', $current->DOCID)
                    ->where('DOCREV', $current->DOCREV)->update([
                        'REVIEWED' => $finalStatus,
                        'REVIEWED_BY' => $ownerId,
                        'REVIEWED_AT' => DB::raw('CURRENT_TIMESTAMP'),
                        'REVIEW_NOTE' => count($notes) ? implode("\n", $notes) : null,
                    ]);
            } else {
                DB::connection('mysql3')->table('masterlist')->where('DOCID', $current->DOCID)
                    ->where('DOCREV', $current->DOCREV)->update(['REVIEWED' => 'PENDING']);
            }
        });

        if ($finalStatus === 'NOK') {
            return response()->json([
                'message' => 'Semua owner sudah menyelesaikan review. Hasil akhir dokumen adalah NOK dan request revisi sekarang dapat dibuat.',
                'final_status' => 'NOK',
            ]);
        }
        if ($finalStatus === 'OK') {
            session()->forget('document_review_request_context');
            return response()->json(['message' => 'All assigned owners reviewed OK. The final document result is OK.', 'final_status' => 'OK']);
        }
        return response()->json(['message' => 'Review Anda tersimpan. Menunggu semua owner menyelesaikan review sebelum hasil akhir dan request revisi tersedia.', 'final_status' => 'PENDING']);
    }

    private function isAssignedOwner($document, $ownerId, $multiOwnerAvailable)
    {
        if ($multiOwnerAvailable) {
            return DB::connection('mysql3')->table('document_owner_assignments')
                ->where('DOCID', $document->DOCID)->where('DOCREV', $document->DOCREV)
                ->where('OWNER_ID', $ownerId)->exists();
        }
        return $document->OWNER_ID !== null && (int) $document->OWNER_ID === (int) $ownerId;
    }

    private function selectedDocuments($selectedIds)
    {
        if (!is_array($selectedIds) || count($selectedIds) === 0 || count($selectedIds) > 100) {
            throw new \InvalidArgumentException('Select between 1 and 100 SOP/WI documents.');
        }

        $documents = [];
        foreach ($selectedIds as $selectedDocument) {
            if (!is_string($selectedDocument)) {
                throw new \InvalidArgumentException('The selected document list is invalid.');
            }
            $decoded = base64_decode($selectedDocument, true);
            $documentKey = $decoded === false ? null : json_decode($decoded, true);
            if (!is_array($documentKey) || count($documentKey) !== 2
                || !is_string($documentKey[0]) || $documentKey[0] === ''
                || !is_string($documentKey[1]) || $documentKey[1] === '') {
                throw new \InvalidArgumentException('The selected document list is invalid.');
            }
            $documents[] = ['DOCID' => $documentKey[0], 'DOCREV' => $documentKey[1]];
        }

        $identities = array_map(function ($document) {
            return json_encode([$document['DOCID'], $document['DOCREV']]);
        }, $documents);
        if (count(array_unique($identities)) !== count($documents)) {
            throw new \InvalidArgumentException('The selected document list contains duplicates.');
        }

        return $documents;
    }

    private function validateOwnerDocumentSelection(array $documents)
    {
        $matches = $this->selectedDocumentsQuery($documents)->get(['DOCID', 'DOCREV']);
        if (count($matches) !== count($documents)) {
            throw new \InvalidArgumentException('A selected document is missing or is not SOP/WI. No changes were saved.');
        }
    }

    private function updateOwnerDocuments(array $documents, $ownerId)
    {
        if (!Schema::connection('mysql3')->hasTable('document_owner_assignments') && count($ownerId) > 1) {
            throw new \InvalidArgumentException('Apply the multi-owner database migration before assigning multiple owners.');
        }
        $primaryOwner = count($ownerId) ? $ownerId[0] : null;
        // Preserve OWNER_ID for older screens while the relation holds every owner.
        $this->selectedDocumentsQuery($documents)->update(['OWNER_ID' => $primaryOwner]);
        if (Schema::connection('mysql3')->hasTable('document_owner_assignments')) {
            foreach ($documents as $document) {
                DB::connection('mysql3')->table('document_owner_assignments')
                    ->where('DOCID', $document['DOCID'])->where('DOCREV', $document['DOCREV'])->delete();
                foreach ($ownerId as $assignedOwnerId) {
                    DB::connection('mysql3')->table('document_owner_assignments')->insert([
                        'DOCID' => $document['DOCID'], 'DOCREV' => $document['DOCREV'],
                        'OWNER_ID' => $assignedOwnerId, 'created_at' => date('Y-m-d H:i:s'),
                        'updated_at' => date('Y-m-d H:i:s'),
                    ]);
                }
            }
        }
    }

    private function selectedDocumentsQuery(array $documents)
    {
        return Masterlist::whereIn('CATID', ['SOP', 'WI'])
            ->where(function ($selection) use ($documents) {
                foreach ($documents as $document) {
                    $selection->orWhere(function ($identity) use ($document) {
                        $identity->where('DOCID', $document['DOCID'])
                            ->where('DOCREV', $document['DOCREV']);
                    });
                }
            });
    }

    private function validatedOwnerId($ownerId)
    {
        if (!is_string($ownerId) && !is_int($ownerId)) {
            throw new \InvalidArgumentException('Select a valid document owner.');
        }
        $ownerId = trim((string) $ownerId);
        if ($ownerId === '' || !ctype_digit($ownerId) || !User::where('id', (int) $ownerId)->exists()) {
            throw new \InvalidArgumentException('Select a valid document owner.');
        }
        return (int) $ownerId;
    }

    private function validatedOwnerIds($ownerIds)
    {
        if (!is_array($ownerIds)) {
            if ($ownerIds === null || $ownerIds === '') {
                return [];
            }
            $ownerIds = [$ownerIds];
        }
        if (count($ownerIds) > 50) {
            throw new \InvalidArgumentException('Select no more than 50 Document Owners per document.');
        }
        $validated = [];
        foreach ($ownerIds as $ownerId) {
            if ($ownerId === null || $ownerId === '') {
                continue;
            }
            $validated[] = $this->validatedOwnerId($ownerId);
        }
        if (count(array_unique($validated)) !== count($validated)) {
            throw new \InvalidArgumentException('A Document Owner was selected more than once.');
        }
        return $validated;
    }

    private function canManageOwner()
    {
        $userLevel = UserLevel::where('userid', Auth::user()->id)->first();
        return $userLevel && $userLevel->role === 'superuser';
    }

    private function annualReviewDueExpression()
    {
        return $this->nextReviewDateExpression().' <= '.($this->isSqlite() ? "DATE('now')" : 'CURDATE()');
    }

    private function nextReviewDateExpression()
    {
        return DocumentReviewCycle::nextReviewDateExpression(DB::connection('mysql3')->getDriverName());
    }

    private function isSqlite()
    {
        return DB::connection('mysql3')->getDriverName() === 'sqlite';
    }
}
