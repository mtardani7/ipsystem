@extends('layouts.app')

@section('content')
<div class="container document-review-page">
	<div class="page-header document-review-header">
		<div>
			<h2>Document Review &amp; Owner Management</h2>
			<p class="text-muted">Manage SOP/WI Document Owners and review status.</p>
		</div>
		@if($canManageOwner && empty($missingColumns))
		<button type="button" class="btn btn-primary" id="preview-review-reminders"
			data-preview-url="{{ route('document_owner.reminders.preview') }}"
			data-tracking-available="{{ $reminderTrackingAvailable ? '1' : '0' }}">
			<i class="fa fa-envelope" aria-hidden="true"></i> Kirim Reminder Review
		</button>
		@endif
	</div>

	@if(!empty($missingColumns))
	<div class="alert alert-warning">
		The application connection cannot find these columns in <code>mysql3.masterlist</code>:
		<strong>{{ implode(', ', $missingColumns) }}</strong>.
	</div>
	@else
	@if(!$multiOwnerAvailable)
	<div class="alert alert-warning">Multi-owner review is unavailable until the additive document owner review migration has been applied. Existing single-owner records remain readable.</div>
	@endif
	@if(Session::has('data'))
	<div class="alert alert-danger">{{ Session::get('data') }}</div>
	@endif
	@if(Session::has('success'))
	<div class="alert alert-success">{{ Session::get('success') }}</div>
	@endif
	@if(Session::has('reminder_result'))
	<?php $reminderResult = Session::get('reminder_result'); ?>
	<div class="alert {{ $reminderResult['failed'] > 0 ? 'alert-warning' : 'alert-success' }}" role="status">
		<strong>Document Review Reminder Result</strong>
		<div>Owners: {{ $reminderResult['owners'] }} | Documents: {{ $reminderResult['documents'] }}</div>
		<div>Emails sent: {{ $reminderResult['emails_sent'] }} | Failed: {{ $reminderResult['failed'] }}</div>
		@if(!empty($reminderResult['failures']))
		<ul class="reminder-failures">
			@foreach($reminderResult['failures'] as $failure)
			<li>{{ $failure['owner'] }} ({{ $failure['email'] }}): {{ $failure['reason'] }}</li>
			@endforeach
		</ul>
		@endif
	</div>
	@endif
	<div id="owner-update-notice" class="alert alert-success owner-update-notice" role="status" aria-live="polite" hidden></div>

	<div class="row summary-cards">
		<div class="col-sm-3 col-xs-6"><div class="summary-card"><span>Active SOP/WI</span><strong>{{ $summary['active'] }}</strong></div></div>
		<div class="col-sm-3 col-xs-6"><div class="summary-card"><span>Without Owner</span><strong>{{ $summary['without_owner'] }}</strong></div></div>
		<div class="col-sm-3 col-xs-6"><div class="summary-card"><span>Ready for Review</span><strong>{{ $summary['review_needed'] }}</strong></div></div>
		<div class="col-sm-3 col-xs-6"><div class="summary-card"><span>Review Completed</span><strong>{{ $summary['review_completed'] }}</strong></div></div>
	</div>

	<div class="filter-panel">
		<form method="GET" action="{{ route('document_owner') }}">
			<div class="row">
				<div class="col-sm-4 col-md-2">
					<div class="form-group">
						<label for="owner_filter_division">Division / Dept</label>
						<select id="owner_filter_division" name="division" class="form-control">
							<option value="">All</option>
							@foreach($divisions as $divisionOption)
							<option value="{{ $divisionOption->DIVID }}" {{ $division == $divisionOption->DIVID ? 'selected' : '' }}>{{ $divisionOption->DIVID }}</option>
							@endforeach
						</select>
					</div>
				</div>
				<div class="col-sm-4 col-md-2">
					<div class="form-group">
						<label for="owner_filter_category">Category</label>
						<select id="owner_filter_category" name="category" class="form-control">
							<option value="ALL" {{ $category == 'ALL' ? 'selected' : '' }}>All SOP/WI</option>
							<option value="SOP" {{ $category == 'SOP' ? 'selected' : '' }}>SOP</option>
							<option value="WI" {{ $category == 'WI' ? 'selected' : '' }}>WI</option>
						</select>
					</div>
				</div>
				@if($canManageOwner)
				<div class="col-sm-4 col-md-2">
					<div class="form-group">
						<label for="owner_filter_owner">Owner</label>
						<select id="owner_filter_owner" name="owner" class="form-control">
							<option value="">All</option>
							<option value="unassigned" {{ $owner == 'unassigned' ? 'selected' : '' }}>Not Assigned</option>
							@foreach($ownerOptions as $ownerOption)
							<option value="{{ $ownerOption->id }}" {{ $owner == $ownerOption->id ? 'selected' : '' }}>{{ $ownerOption->username }} - {{ $ownerOption->name }}</option>
							@endforeach
						</select>
					</div>
				</div>
				@endif
				<div class="col-sm-4 col-md-2">
					<div class="form-group">
						<label for="owner_filter_status">Review Status</label>
						<select id="owner_filter_status" name="status" class="form-control">
							<option value="ALL" {{ $status == 'ALL' ? 'selected' : '' }}>All</option>
							<option value="NOT_SET" {{ $status == 'NOT_SET' ? 'selected' : '' }}>Not Set</option>
							<option value="NOT_DUE" {{ $status == 'NOT_DUE' ? 'selected' : '' }}>Not Due</option>
							<option value="OK" {{ $status == 'OK' ? 'selected' : '' }}>OK</option>
							<option value="NOK" {{ $status == 'NOK' ? 'selected' : '' }}>NOK</option>
							<option value="NEEDS_REVIEW" {{ $status == 'NEEDS_REVIEW' ? 'selected' : '' }}>Needs Review</option>
						</select>
					</div>
				</div>
				<div class="col-sm-4 col-md-2">
					<div class="form-group">
						<label for="owner_filter_document_status">Document Status</label>
						<select id="owner_filter_document_status" name="document_status" class="form-control">
							<option value="ACTIVE" {{ $documentStatus == 'ACTIVE' ? 'selected' : '' }}>Active</option>
							<option value="OBSOLETE" {{ $documentStatus == 'OBSOLETE' ? 'selected' : '' }}>Obsolete</option>
							<option value="ALL" {{ $documentStatus == 'ALL' ? 'selected' : '' }}>All</option>
						</select>
					</div>
				</div>
				<div class="col-sm-8 col-md-2">
					<div class="form-group">
						<label for="owner_filter_search">Search</label>
						<input id="owner_filter_search" type="search" name="search" class="form-control" value="{{ $search }}" placeholder="Doc ID / Description">
					</div>
				</div>
			</div>
			<div class="filter-actions">
				<label class="checkbox-inline"><input type="checkbox" name="need_review" value="1" {{ $needReview ? 'checked' : '' }}> Need Review Only</label>
				@if($canManageOwner)
				<label class="checkbox-inline"><input type="checkbox" name="my_documents" value="1" {{ $myDocuments ? 'checked' : '' }}> My Documents</label>
				@endif
				<div>
					<a href="{{ route('document_owner') }}" class="btn btn-default">Reset</a>
					<button type="submit" class="btn btn-primary">Apply Filter</button>
				</div>
			</div>
		</form>
	</div>
	@if($hasActiveFilters)
	<div class="active-filter-indicator"><i class="fa fa-filter"></i> Filters are active <a href="{{ route('document_owner') }}">Clear filters</a></div>
	@endif

	@if($canManageOwner)
	<div class="bulk-toolbar">
		<div><strong>Selected:</strong> <span id="selected-document-count">0 documents</span></div>
		<div class="bulk-actions">
			<label class="checkbox-inline"><input type="checkbox" class="select-all-documents"> Select All on this page</label>
			<button type="button" class="btn btn-primary bulk-action-button" data-bulk-action="owner" disabled>Assign owners to selected</button>
		</div>
	</div>
	@endif

	<div class="table-responsive document-table-wrap">
		<table class="table table-bordered table-hover document-table">
			<thead><tr>
				@if($canManageOwner)<th class="selection-column"><input type="checkbox" class="select-all-documents" aria-label="Select all current page"></th>@endif
				<th class="document-id">Doc ID</th><th class="document-description-cell">Description</th><th class="division-cell">Division</th><th class="category-cell">Category</th><th class="document-owners-cell">Document Owners</th><th class="review-date-cell">Last Review<br>Date</th><th class="review-date-cell">Next Review<br>Date</th><th class="review-status-cell">Review Status</th><th class="review-note">Review Notes</th><th class="document-action-cell">Action</th>
			</tr></thead>
			<tbody>
				@forelse($documents as $document)
				<?php
					$reviewStatus = strtoupper((string) ($document->FINAL_REVIEW_STATUS ?: $document->REVIEWED));
					$reviewIsDue = (bool) $document->ANNUAL_REVIEW_DUE;
					$isCurrentReview = (bool) $document->REVIEWED_FOR_CURRENT_REVISION;
					$showReviewAction = $currentUserId && in_array((int) $currentUserId, $document->ASSIGNED_OWNER_IDS, true)
						&& $document->DOCSTATUS === 'Active';
					$canReviewDocument = $showReviewAction && $reviewIsDue && !$document->MY_REVIEW && $reviewStatus !== 'NOK';
					$assignedOwnerLabels = [];
					foreach ($document->ASSIGNED_OWNER_NAMES as $ownerIndex => $ownerName) {
						$assignedOwnerId = $document->ASSIGNED_OWNER_IDS[$ownerIndex];
						$ownerResponse = isset($document->OWNER_RESPONSES[$assignedOwnerId]) ? $document->OWNER_RESPONSES[$assignedOwnerId] : null;
						$assignedOwnerLabels[] = $ownerName.' ('.($ownerResponse ? $ownerResponse->REVIEWED : 'Waiting').')';
					}
					$assignedOwnerLabel = count($assignedOwnerLabels) ? implode(', ', $assignedOwnerLabels) : 'Not Assigned';
					$reviewNoteLabel = $document->REVIEW_NOTE;
					if (count($document->OWNER_RESPONSES)) {
						$reviewNoteParts = [];
						foreach ($document->OWNER_RESPONSES as $ownerResponse) {
							if ($ownerResponse->REVIEW_NOTE) $reviewNoteParts[] = $ownerResponse->REVIEW_NOTE;
						}
						$reviewNoteLabel = count($reviewNoteParts) ? implode(' | ', $reviewNoteParts) : null;
					}
					if (!$document->EFFECTIVE_REVISION_DATE && !$document->REVIEWED_AT) {
						$reviewLabel = 'NOT SET';
					} elseif ($reviewStatus === 'PENDING') {
						$reviewLabel = 'PENDING ('.$document->REVIEW_PROGRESS.')';
					} elseif ($reviewIsDue) {
						$reviewLabel = 'NEEDS REVIEW';
					} elseif ($isCurrentReview && in_array($reviewStatus, ['OK', 'NOK'], true)) {
						$reviewLabel = $reviewStatus;
					} else {
						$reviewLabel = 'NOT DUE';
					}
					$reviewClass = $reviewStatus === 'OK' ? 'label-success' : ($reviewStatus === 'NOK' ? 'label-danger' : (($reviewIsDue || $reviewStatus === 'PENDING') ? 'label-warning' : 'label-default'));
				?>
				<tr>
					@if($canManageOwner)
					<td class="selection-column"><input type="checkbox" class="document-selection" value="{{ base64_encode(json_encode([$document->DOCID, $document->DOCREV])) }}"
						data-current-owner="{{ $assignedOwnerLabel }}" data-current-owner-ids="{{ implode(',', array_map('intval', $document->ASSIGNED_OWNER_IDS)) }}"></td>
					@endif
					<td class="document-id">{{ $document->DOCID }}<small>Rev {{ $document->DOCREV }}</small></td>
					<td class="document-description-cell"><div class="document-description-content" title="{{ $document->DOCDESC }}">{{ $document->DOCDESC }}</div></td>
					<td class="division-cell">{{ $document->DIVID }}</td>
					<td class="category-cell"><span class="category-badge">{{ $document->CATID }}</span></td>
					<td class="document-owners-cell">
						@if($canManageOwner)
							<div class="owner-summary">
							@if(count($document->ASSIGNED_OWNER_NAMES))
								@foreach($document->ASSIGNED_OWNER_NAMES as $ownerIndex => $ownerName)
								<?php $ownerId = $document->ASSIGNED_OWNER_IDS[$ownerIndex]; $ownerResponse = isset($document->OWNER_RESPONSES[$ownerId]) ? $document->OWNER_RESPONSES[$ownerId] : null; ?>
									<span class="owner-chip" title="{{ $ownerName }} — {{ $ownerResponse ? $ownerResponse->REVIEWED : 'Waiting' }}"><span>{{ $ownerName }}</span><small>{{ $ownerResponse ? $ownerResponse->REVIEWED : 'Waiting' }}</small></span>
								@endforeach
							@else
								<span class="text-muted">Belum ditugaskan</span>
							@endif
							</div>
							<button type="button" class="btn btn-default btn-xs edit-document-owners"
								data-document-token="{{ base64_encode(json_encode([$document->DOCID, $document->DOCREV])) }}"
								data-current-owner-ids="{{ implode(',', array_map('intval', $document->ASSIGNED_OWNER_IDS)) }}"
								data-current-owner="{{ $assignedOwnerLabel }}">Kelola owner</button>
						@else
						{{ $assignedOwnerLabel }}
						@endif
					</td>
					<td class="review-date-cell">{{ $document->REVIEWED_AT ? date('d-m-Y', strtotime($document->REVIEWED_AT)) : '—' }}</td>
					<td class="review-date-cell">{{ $document->NEXT_REVIEW_DATE ? date('d-m-Y', strtotime($document->NEXT_REVIEW_DATE)) : '—' }}</td>
					<td class="review-status-cell">
						<span class="label {{ $reviewClass }}">{{ $reviewLabel }}</span>
						@if(count($document->ASSIGNED_OWNER_NAMES))
						<div class="review-owner-badges">
							@foreach($document->ASSIGNED_OWNER_NAMES as $ownerIndex => $ownerName)
							<?php
								$reviewOwnerId = $document->ASSIGNED_OWNER_IDS[$ownerIndex];
								$reviewOwnerResponse = isset($document->OWNER_RESPONSES[$reviewOwnerId]) ? $document->OWNER_RESPONSES[$reviewOwnerId] : null;
								$reviewOwnerStatus = $reviewOwnerResponse ? strtoupper($reviewOwnerResponse->REVIEWED) : 'WAITING';
								$reviewOwnerClass = $reviewOwnerStatus === 'OK' ? 'owner-status-ok' : ($reviewOwnerStatus === 'NOK' ? 'owner-status-nok' : 'owner-status-waiting');
							?>
							<span class="review-owner-badge {{ $reviewOwnerClass }}" title="{{ $ownerName }}: {{ $reviewOwnerStatus }}">
								<span>{{ $ownerName }}</span><strong>{{ $reviewOwnerStatus }}</strong>
							</span>
							@endforeach
						</div>
						@endif
					</td>
					<td class="review-note"><div class="review-note-content" title="{{ $reviewNoteLabel ?: 'No review note' }}">{{ $reviewNoteLabel ?: 'No review note' }}</div></td>
					<td class="document-action-cell">
						<div class="document-actions">
						@if($showReviewAction && $canReviewDocument)
						<button type="button" class="btn btn-primary btn-xs document-review-trigger"
							data-document-id="{{ $document->DOCID }}"
							data-document-revision="{{ $document->DOCREV }}"
							data-document-description="{{ $document->DOCDESC }}"
							data-revision-date="{{ $document->EFFECTIVE_REVISION_DATE ? date('d-m-Y', strtotime($document->EFFECTIVE_REVISION_DATE)) : 'Not Set' }}"
							data-next-review-date="{{ $document->NEXT_REVIEW_DATE ? date('d-m-Y', strtotime($document->NEXT_REVIEW_DATE)) : 'Not Set' }}"
							data-owner-name="{{ $assignedOwnerLabel }}">Review</button>
						@elseif($showReviewAction && $document->ALL_OWNERS_REVIEWED && $reviewStatus === 'NOK' && $document->REVIEW_REQUEST_ID)
							@if($document->REVIEW_REQUEST_SAVED)
							<a href="{{ url('/history_req_view/'.$document->REVIEW_REQUEST_ID) }}" class="btn btn-info btn-xs">Request #{{ $document->REVIEW_REQUEST_ID }}</a>
							@else
							<form method="post" action="{{ route('document_owner.request') }}" class="document-request-form">
								{{ csrf_field() }}
								<input type="hidden" name="document_id" value="{{ $document->DOCID }}">
								<input type="hidden" name="document_revision" value="{{ $document->DOCREV }}">
								<button type="submit" class="btn btn-warning btn-xs">Lanjutkan Draft #{{ $document->REVIEW_REQUEST_ID }}</button>
							</form>
							@endif
						@elseif($showReviewAction && $document->ALL_OWNERS_REVIEWED && $reviewStatus === 'NOK' && $document->REVIEW_REQUEST_CREATED_BY)
							<form method="post" action="{{ route('document_owner.request') }}" class="document-request-form">
								{{ csrf_field() }}
								<input type="hidden" name="document_id" value="{{ $document->DOCID }}">
								<input type="hidden" name="document_revision" value="{{ $document->DOCREV }}">
								<button type="submit" class="btn btn-warning btn-xs">Lanjutkan Request</button>
							</form>
						@elseif($showReviewAction && $document->ALL_OWNERS_REVIEWED && $reviewStatus === 'NOK')
							@if($requestLinksAvailable)
							<form method="post" action="{{ route('document_owner.request') }}" class="document-request-form">
								{{ csrf_field() }}
								<input type="hidden" name="document_id" value="{{ $document->DOCID }}">
								<input type="hidden" name="document_revision" value="{{ $document->DOCREV }}">
								<button type="submit" class="btn btn-warning btn-xs" title="Buat Request Revisi">Request Revisi</button>
							</form>
							@else
							<button type="button" class="btn btn-default btn-xs" disabled title="Request-link migration belum diterapkan.">Buat Request Revisi</button>
							@endif
						@elseif($showReviewAction && $document->MY_REVIEW)
						<button type="button" class="btn btn-default btn-xs document-review-disabled" disabled title="Review Anda sudah tersimpan." aria-label="Review sudah dikirim">Submitted</button>
						@elseif($showReviewAction)
						<button type="button" class="btn btn-default btn-xs document-review-disabled" disabled title="Annual review belum jatuh tempo." aria-label="Review belum jatuh tempo">Belum jatuh tempo</button>
						@endif
						<form method="post" action="{{ route('viewdoc') }}" class="document-view-form">
							{{ csrf_field() }}
							<input type="hidden" name="view_type" value="uncontrolled">
							<input type="hidden" name="id" value="{{ $document->DOCID }}">
							<input type="hidden" name="rev" value="{{ $document->DOCREV }}">
							<button type="submit" class="btn btn-default btn-xs document-view-button"><i class="fa fa-eye" aria-hidden="true"></i> View</button>
						</form>
						</div>
					</td>
				</tr>
				@empty
				<tr><td colspan="{{ $canManageOwner ? 11 : 10 }}" class="empty-state">
					@if(!$canManageOwner)
					<strong>Tidak ada dokumen untuk direview.</strong><br>
					Belum ada SOP/WI yang ditugaskan kepada Anda sebagai Document Owner.
					@else
					No SOP/WI documents found.
					@endif
				</td></tr>
				@endforelse
			</tbody>
		</table>
	</div>
	{{ $documents->links() }}

	@if($canManageOwner)
	<div class="modal fade" id="bulkActionModal" tabindex="-1" role="dialog" aria-labelledby="bulkActionTitle">
		<div class="modal-dialog" role="document">
			<div class="modal-content">
				<form method="post" action="{{ route('document_owner.bulk') }}" id="bulk-action-form">
					{{ csrf_field() }}
					<input type="hidden" name="bulk_action" id="bulk_action">
					<div id="selected-document-inputs"></div>
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="bulkActionTitle">Bulk Document Action</h4>
					</div>
					<div class="modal-body">
						<p class="owner-modal-count"><strong id="modal-selected-count">0</strong> dokumen dipilih</p>
						<p id="modal-current-owners" class="text-muted"></p>
						<div class="form-group action-owner">
							<label>Document Owners</label>
							@if($multiOwnerAvailable)
							<p class="help-block owner-modal-instructions">Pilih semua orang yang bertanggung jawab. Daftar owner yang dipilih akan diterapkan ke setiap dokumen.</p>
							<div class="owner-picker-search-wrap">
								<input type="search" id="owner-picker-search" class="form-control" placeholder="Cari nama atau username..." autocomplete="off">
							</div>
							<div class="owner-choice-list" id="bulk-owner-options">
								@foreach($ownerUsers as $ownerUser)
								<label class="owner-choice" data-owner-search="{{ strtolower($ownerUser->username.' '.$ownerUser->name) }}">
									<input type="checkbox" name="owner_ids[]" value="{{ $ownerUser->id }}">
									<span><strong>{{ $ownerUser->name ?: $ownerUser->username }}</strong><small>{{ $ownerUser->username }}</small></span>
								</label>
								@endforeach
								<p class="owner-choice-empty text-muted" hidden>Tidak ada owner yang cocok.</p>
							</div>
							<div class="owner-selection-summary"><strong><span id="owner-selection-count">0</span> owner dipilih</strong><span id="owner-selection-names" class="text-muted"></span></div>
							<div class="alert alert-warning owner-empty-warning">Jika tidak memilih owner, semua owner pada dokumen terpilih akan dihapus.</div>
							@else
							<select id="bulk_owner_id" name="owner_id" class="form-control">
								<option value="">Not Assigned</option>
								@foreach($ownerUsers as $ownerUser)
								<option value="{{ $ownerUser->id }}">{{ $ownerUser->username }} - {{ $ownerUser->name }}</option>
								@endforeach
							</select>
							@endif
						</div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
						<button type="submit" class="btn btn-primary" id="save-bulk-action">Simpan owner</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	@endif
	@if($canManageOwner)
	<div class="modal fade" id="reviewReminderModal" tabindex="-1" role="dialog" aria-labelledby="reviewReminderTitle">
		<div class="modal-dialog" role="document">
			<div class="modal-content">
				<form method="post" action="{{ route('document_owner.reminders.send') }}" id="review-reminder-form">
					{{ csrf_field() }}
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="reviewReminderTitle">Pengaturan Reminder Review</h4>
					</div>
					<div class="modal-body">
						<div class="row">
							<div class="col-sm-4">
								<div class="form-group">
									<label for="reminder-review-years">Periode review (tahun)</label>
									<input class="form-control reminder-setting" type="number" id="reminder-review-years" name="review_years" min="1" max="10" required value="{{ $reminderSettings['review_years'] }}">
								</div>
							</div>
							<div class="col-sm-4">
								<div class="form-group">
									<label for="reminder-count">Jumlah pengingat</label>
									<input class="form-control reminder-setting" type="number" id="reminder-count" name="reminder_count" min="1" max="15" required value="{{ $reminderSettings['reminder_count'] }}">
								</div>
							</div>
							<div class="col-sm-4">
								<div class="form-group">
									<label for="reminder-window-days">Rentang pengingat (hari)</label>
									<input class="form-control reminder-setting" type="number" id="reminder-window-days" name="reminder_window_days" min="1" max="90" required value="{{ $reminderSettings['reminder_window_days'] }}">
								</div>
							</div>
						</div>
						<p class="text-muted">Pengingat akan dibagi rata selama rentang yang dipilih. Pengaturan langsung berlaku, termasuk untuk rangkaian pengingat yang sedang berjalan.</p>
						<p>Dokumen yang akan dikirimkan:</p>
						<ul class="list-unstyled reminder-preview-counts">
							<li><strong id="reminder-preview-documents">0</strong> Documents</li>
							<li><strong id="reminder-preview-owners">0</strong> Owners</li>
						</ul>
						<div class="alert alert-warning">
							<strong>Belum memiliki owner: <span id="reminder-preview-unassigned">0</span> dokumen</strong><br>
							Dokumen tanpa owner tidak akan menerima pengingat.
						</div>
						<p>Setiap owner menerima satu email berisi dokumen yang sudah jatuh tempo.</p>
						<div id="reminder-tracking-warning" class="alert alert-danger" hidden>
							Reminder sending requires the additive cycle-tracking migration. No emails can be sent until it is applied.
						</div>
						<div id="reminder-preview-error" class="alert alert-danger" hidden></div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
						<button type="submit" class="btn btn-primary" id="send-review-reminders" disabled>Review &amp; Send</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	@endif
	<div class="modal fade" id="documentReviewModal" tabindex="-1" role="dialog" aria-labelledby="documentReviewTitle">
		<div class="modal-dialog" role="document">
			<div class="modal-content">
				<form method="post" action="{{ route('document_owner.review') }}" id="document-review-form">
					{{ csrf_field() }}
					<input type="hidden" name="document_id" id="review-document-id">
					<input type="hidden" name="document_revision" id="review-document-revision">
					<div class="modal-header">
						<button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
						<h4 class="modal-title" id="documentReviewTitle">Document Review</h4>
					</div>
					<div class="modal-body">
						<dl class="dl-horizontal">
							<dt>Document</dt><dd id="review-document-label"></dd>
							<dt>Description</dt><dd id="review-document-description"></dd>
							<dt>Revision</dt><dd id="review-document-revision-label"></dd>
							<dt>Revision Date</dt><dd id="review-revision-date"></dd>
							<dt>Review Due</dt><dd id="review-next-review-date"></dd>
							<dt>Owner</dt><dd id="review-owner-name"></dd>
						</dl>
						<div class="form-group">
							<label>Review Result</label>
							<div>
								<label class="radio-inline"><input type="radio" name="review_status" value="OK" required> OK</label>
								<label class="radio-inline"><input type="radio" name="review_status" value="NOK" required> NOK</label>
							</div>
						</div>
						<div class="form-group">
							<label for="review-note">Review Note</label>
							<textarea id="review-note" name="review_note" class="form-control" rows="3"></textarea>
						</div>
						<div id="review-form-error" class="alert alert-danger" hidden></div>
					</div>
					<div class="modal-footer">
						<button type="button" class="btn btn-default" data-dismiss="modal">Cancel</button>
						<button type="submit" class="btn btn-primary" id="submit-document-review">Submit Review</button>
					</div>
				</form>
			</div>
		</div>
	</div>
	@endif
</div>

<style>
	.document-review-page { max-width: 1440px; padding-bottom:80px; }
	.document-review-header { display:flex; align-items:center; justify-content:space-between; gap:16px; border-bottom:1px solid #ddd; margin:20px 0; padding-bottom:12px; }
	.document-review-header h2 { margin:0 0 6px; font-size:22px; font-weight:500; color:#333; }
	.document-review-header p { margin:0; }
	.summary-cards { margin-bottom:8px; }
	.summary-card { display:flex; flex-direction:column; min-height:82px; margin-bottom:15px; padding:14px 16px; border:1px solid #ccc; border-left:4px solid #337ab7; border-radius:3px; background:#fff; }
	.summary-card span { color:#555; font-size:13px; }
	.summary-card strong { margin-top:5px; color:#333; font-size:24px; line-height:1.1; }
	.reminder-preview-counts { display:flex; gap:24px; margin:10px 0 16px; font-size:16px; }
	#reviewReminderModal .modal-body { padding-bottom:28px; }
	.reminder-failures { margin:8px 0 0; }
	.filter-panel { margin-bottom:15px; padding:15px; border:1px solid #ccc; border-radius:3px; background:#fff; }
	.filter-panel .form-group { width:100%; margin-bottom:10px; }
	.filter-panel label { color:#333; font-size:12px; font-weight:600; }
	.filter-panel .form-control { width:100%; }
	.filter-actions { display:flex; align-items:center; justify-content:space-between; gap:12px; }
	.filter-actions > div { white-space:nowrap; }
	.active-filter-indicator { margin:-5px 0 12px; color:#555; font-size:12px; }
	.active-filter-indicator a { margin-left:8px; }
	.bulk-toolbar { display:flex; justify-content:space-between; align-items:center; gap:12px; margin:16px 0 10px; padding:12px 14px; border:1px solid #ccc; border-radius:3px; background:#f5f5f5; }
	.bulk-actions { display:flex; align-items:center; gap:8px; }
	.owner-summary { display:flex; flex-wrap:wrap; gap:5px; margin-bottom:6px; }
	.owner-chip { display:flex; align-items:center; justify-content:space-between; gap:6px; width:100%; max-width:205px; padding:4px 7px; border:1px solid #d8dee5; border-radius:14px; background:#f7f9fb; color:#333; font-size:12px; }
	.owner-chip > span { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
	.owner-chip small { color:#666; white-space:nowrap; }
	.document-table-wrap { border:1px solid #ccc; border-radius:3px; }
	.document-table { width:100%; min-width:1040px; table-layout:fixed; margin:0; background:#fff; }
	.document-table thead th { position:sticky; top:0; z-index:1; background:#666; color:#fff; font-size:12px; font-weight:700; }
	.document-table td, .document-table th { vertical-align:middle !important; padding:8px 7px !important; overflow:hidden; }
	.document-table .selection-column { width:30px; text-align:center; }
	.document-id { width:120px; font-weight:600; color:#333; overflow-wrap:anywhere; }
	.document-id small { display:block; margin-top:3px; color:#666; font-weight:400; }
	.document-description-cell { width:125px; }
	.document-description-content { display:-webkit-box; overflow:hidden; -webkit-box-orient:vertical; -webkit-line-clamp:3; overflow-wrap:anywhere; }
	.division-cell { width:55px; text-align:center; overflow-wrap:anywhere; }
	.category-cell { width:60px; text-align:center; }
	.document-owners-cell { width:130px; }
	.category-badge { display:inline-block; min-width:36px; padding:3px 7px; border-radius:3px; background:#777; color:#fff; text-align:center; font-size:11px; font-weight:600; }
	.document-table .label { display:inline-block; padding:5px 7px; }
	.review-status-cell { width:135px; }
	.review-owner-badges { display:flex; flex-direction:column; gap:3px; margin-top:5px; }
	.review-owner-badge { display:flex; align-items:center; justify-content:space-between; gap:5px; max-width:100%; padding:3px 5px; border:1px solid #d9dee3; border-radius:3px; font-size:10px; line-height:1.25; }
	.review-owner-badge > span { min-width:0; overflow:hidden; text-overflow:ellipsis; white-space:nowrap; }
	.review-owner-badge strong { flex:0 0 auto; font-size:9px; }
	.owner-status-ok { background:#f0f8f0; border-color:#d2e8d2; color:#3c763d; }
	.owner-status-nok { background:#fcf1f0; border-color:#ebc7c4; color:#a94442; }
	.owner-status-waiting { background:#f5f5f5; color:#666; }
	.document-action-cell { width:135px; min-width:130px; }
	.document-actions { display:grid; grid-template-columns:repeat(2, minmax(0, 1fr)); align-items:stretch; gap:4px; min-width:0; white-space:normal; }
	.document-view-form { display:block; margin:0; }
	.document-request-form { display:inline-block; margin:0; }
	.document-actions .btn { width:100%; min-width:0; padding:4px 5px; font-size:11px; white-space:normal; line-height:1.2; }
	.document-actions > a { grid-column:1 / -1; }
	.review-date-cell { width:76px; white-space:nowrap; text-align:center; }
	.document-table th.review-date-cell { white-space:normal; line-height:1.2; }
	.review-note { width:110px; }
	.review-note-content { display:-webkit-box; overflow:hidden; -webkit-box-orient:vertical; -webkit-line-clamp:3; overflow-wrap:anywhere; }
	.document-review-disabled { cursor:not-allowed; opacity:.65; }
	.document-view-button { color:#333; }
	.document-view-button:hover, .document-view-button:focus { color:#23527c; border-color:#adadad; background:#e6e6e6; }
	.empty-state { padding:32px !important; color:#555; text-align:center; }
	.action-owner { margin:18px 0 0; }
	.owner-modal-count { padding:10px 12px; border-radius:4px; background:#f4f7fa; }
	.owner-modal-instructions { margin:0 0 10px; }
	.owner-picker-search-wrap { margin-bottom:8px; }
	.owner-choice-list { max-height:300px; overflow-y:auto; border:1px solid #d5dce3; border-radius:4px; }
	.owner-choice { display:flex; align-items:center; gap:10px; margin:0; padding:9px 11px; border-bottom:1px solid #edf0f2; cursor:pointer; }
	.owner-choice:last-of-type { border-bottom:0; }
	.owner-choice:hover { background:#f5f8fb; }
	.owner-choice input { flex:0 0 auto; width:17px; height:17px; margin:0; }
	.owner-choice > span { display:flex; flex-direction:column; min-width:0; }
	.owner-choice > span strong { color:#333; font-weight:600; }
	.owner-choice > span small { color:#666; }
	.owner-choice[hidden], .owner-choice-empty[hidden], .owner-update-notice[hidden] { display:none !important; }
	.owner-choice-empty { margin:0; padding:12px; }
	.owner-selection-summary { display:flex; flex-direction:column; gap:3px; margin:10px 0; }
	.owner-selection-summary #owner-selection-names { font-size:12px; overflow-wrap:anywhere; }
	.owner-empty-warning { margin:10px 0 0; padding:8px 10px; font-size:12px; }
	.owner-update-notice { position:fixed; top:15px; right:20px; z-index:1100; box-shadow:0 2px 7px rgba(0,0,0,.18); }
	@media (max-width:767px) {
		.document-review-header { align-items:flex-start; }
		.document-review-header h2 { font-size:20px; }
		.filter-actions, .bulk-toolbar { align-items:flex-start; flex-direction:column; }
		.bulk-actions { flex-wrap:wrap; width:100%; }
		.owner-choice-list { max-height:45vh; }
		#bulkActionModal .modal-dialog { margin:10px; }
		#bulkActionModal .modal-body { max-height:calc(100vh - 145px); overflow-y:auto; }
		.summary-card { min-height:76px; padding:12px; }
		.summary-card strong { font-size:21px; }
		.document-table { min-width:1040px; }
		.document-action-cell { width:130px; min-width:125px; }
		.document-actions { gap:4px; }
	}
</style>
<script>
	(function ($) {
		var selectedAction = '';
		function normalizedOwnerIds(value) {
			return (value || '').split(',').filter(function (id) { return id !== ''; }).sort();
		}
		function updateOwnerSelectionSummary() {
			var selected = $('#bulk-owner-options input[name="owner_ids[]"]:checked');
			$('#owner-selection-count').text(selected.length);
			$('#owner-selection-names').text(selected.map(function () {
				return $(this).closest('.owner-choice').find('strong').text();
			}).get().join(', '));
		}
		function openOwnerEditor(tokens, ownerIds, currentOwnerText, mixedOwners) {
			selectedAction = 'owner';
			$('#bulk_action').val(selectedAction);
			$('#bulkActionTitle').text(tokens.length === 1 ? 'Kelola Document Owner' : 'Atur owner untuk beberapa dokumen');
			$('#save-bulk-action').text('Simpan owner');
			var inputContainer = $('#selected-document-inputs').empty();
			$.each(tokens, function (_, token) {
				$('<input>').attr({type: 'hidden', name: 'selected_documents[]', value: token}).appendTo(inputContainer);
			});
			$('#modal-selected-count').text(tokens.length);
			$('#modal-current-owners').text(mixedOwners
				? 'Penugasan saat ini berbeda-beda. Pilih daftar owner lengkap yang akan digunakan untuk semua dokumen.'
				: 'Owner saat ini: ' + (currentOwnerText || 'Belum ditugaskan'));
			$('#owner-picker-search').val('').trigger('input');
			$('#bulk-owner-options input[name="owner_ids[]"]').prop('checked', false);
			$.each(ownerIds || [], function (_, id) {
				$('#bulk-owner-options input[name="owner_ids[]"][value="' + id + '"]').prop('checked', true);
			});
			$('#bulk_owner_id').val(ownerIds && ownerIds.length ? ownerIds[0] : '');
			updateOwnerSelectionSummary();
			$('#bulkActionModal').modal('show');
		}
		function updateSelectionState() {
			var count = $('.document-selection:checked').length;
			$('#selected-document-count').text(count + ' document' + (count === 1 ? '' : 's'));
			$('.bulk-action-button').prop('disabled', count === 0);
			$('.select-all-documents').prop('checked',
				$('.document-selection').length > 0 && count === $('.document-selection').length);
		}
		$('.select-all-documents').on('change', function () {
			$('.document-selection').prop('checked', this.checked);
			updateSelectionState();
		});
		$(document).on('change', '.document-selection', updateSelectionState);
		$('.bulk-action-button').on('click', function () {
			var selectedDocuments = $('.document-selection:checked');
			var tokens = [];
			$('.document-selection:checked').each(function () {
				tokens.push($(this).val());
			});
			var currentOwnerIds = selectedDocuments.map(function () {
				return normalizedOwnerIds($(this).attr('data-current-owner-ids')).join(',');
			}).get();
			var uniqueOwnerSets = currentOwnerIds.filter(function (ids, index, values) { return values.indexOf(ids) === index; });
			var mixedOwners = uniqueOwnerSets.length > 1;
			var initialOwnerIds = mixedOwners ? [] : normalizedOwnerIds(currentOwnerIds[0]);
			var currentOwners = selectedDocuments.map(function () { return $(this).attr('data-current-owner'); }).get()
				.filter(function (owner, index, owners) { return owners.indexOf(owner) === index; });
			openOwnerEditor(tokens, initialOwnerIds, mixedOwners ? '' : currentOwners[0], mixedOwners);
		});
		$(document).on('click', '.edit-document-owners', function () {
			var button = $(this);
			openOwnerEditor([button.attr('data-document-token')], normalizedOwnerIds(button.attr('data-current-owner-ids')),
				button.attr('data-current-owner'), false);
		});
		$('#owner-picker-search').on('input', function () {
			var search = $.trim($(this).val().toLowerCase());
			var visibleCount = 0;
			$('.owner-choice').each(function () {
				var matches = $(this).attr('data-owner-search').indexOf(search) !== -1;
				$(this).prop('hidden', !matches);
				if (matches) visibleCount++;
			});
			$('.owner-choice-empty').prop('hidden', visibleCount > 0);
		});
		$(document).on('change', '#bulk-owner-options input[name="owner_ids[]"]', updateOwnerSelectionSummary);
		function loadReminderPreview() {
			var button = $('#preview-review-reminders');
			var sendButton = $('#send-review-reminders').prop('disabled', true);
			$('#reminder-preview-error').prop('hidden', true).text('');
			$('#reminder-tracking-warning').prop('hidden', true);
			$('#reminder-preview-documents, #reminder-preview-owners, #reminder-preview-unassigned').text('…');
			$.ajax({
				url: button.attr('data-preview-url'),
				method: 'GET',
				data: {
					review_years: $('#reminder-review-years').val(),
					reminder_count: $('#reminder-count').val(),
					reminder_window_days: $('#reminder-window-days').val()
				},
				dataType: 'json',
				headers: {'Accept': 'application/json'}
			}).done(function (preview) {
				$('#reminder-preview-documents').text(preview.documents);
				$('#reminder-preview-owners').text(preview.owners);
				$('#reminder-preview-unassigned').text(preview.without_owner);
				$('#reminder-tracking-warning').prop('hidden', preview.tracking_available);
				sendButton.prop('disabled', !preview.tracking_available)
				.text(preview.documents === 0 ? 'Simpan Pengaturan' : 'Simpan & Kirim');
			}).fail(function (xhr) {
				var response = xhr.responseJSON || {};
				$('#reminder-preview-error').text(response.message || 'Reminder preview could not be loaded.').prop('hidden', false);
			});
		}
		$('#preview-review-reminders').on('click', function () {
			$('#reviewReminderModal').modal('show');
			loadReminderPreview();
		});
		$(document).on('change', '.reminder-setting', loadReminderPreview);
		$('#review-reminder-form').on('submit', function () {
			$('#send-review-reminders').prop('disabled', true).text('Menyimpan…');
		});
		$('#bulk-action-form').on('submit', function (event) {
			if (!$('#selected-document-inputs input').length) {
				event.preventDefault();
				alert('Select at least one SOP/WI document.');
				return;
			}
			if ($('#bulk-owner-options').length && !$('#bulk-owner-options input[name="owner_ids[]"]:checked').length
				&& !window.confirm('Tidak ada owner yang dipilih. Hapus semua owner dari '+$('#selected-document-inputs input').length+' dokumen?')) {
				event.preventDefault();
			}
		});
		$(document).on('click', '.document-review-trigger', function () {
			var button = $(this);
			$('#review-document-id').val(button.attr('data-document-id'));
			$('#review-document-revision').val(button.attr('data-document-revision'));
			$('#review-document-label').text(button.attr('data-document-id'));
			$('#review-document-description').text(button.attr('data-document-description'));
			$('#review-document-revision-label').text('Rev ' + button.attr('data-document-revision'));
			$('#review-revision-date').text(button.attr('data-revision-date'));
			$('#review-next-review-date').text(button.attr('data-next-review-date'));
			$('#review-owner-name').text(button.attr('data-owner-name'));
			$('#document-review-form')[0].reset();
			$('#review-document-id').val(button.attr('data-document-id'));
			$('#review-document-revision').val(button.attr('data-document-revision'));
			$('#review-form-error').prop('hidden', true).text('');
			$('#documentReviewModal').modal('show');
		});
		$('#document-review-form').on('submit', function (event) {
			event.preventDefault();
			var form = $(this);
			var submitButton = $('#submit-document-review').prop('disabled', true);
			$.ajax({
				url: form.attr('action'),
				method: 'POST',
				dataType: 'json',
				data: form.serialize(),
				headers: {'Accept': 'application/json'}
			}).done(function (response) {
				$('#documentReviewModal').modal('hide');
				$('#owner-update-notice').removeClass('alert-danger').addClass('alert-success')
					.text(response.message).prop('hidden', false);
				window.setTimeout(function () { window.location.reload(); }, 1200);
			}).fail(function (xhr) {
				var response = xhr.responseJSON || {};
				$('#review-form-error').text(response.message || 'Review submission failed.').prop('hidden', false);
			}).always(function () {
				submitButton.prop('disabled', false);
			});
		});
	})(jQuery);
</script>
@endsection
