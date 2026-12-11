@extends('layouts.app')

@section('content')
<div class="container">

	@if (Session::has('data'))
	<div class="custom-alerts alert alert-success fade in">
		{{ Session::get('data')}}
	</div>
	@endif

<div>
<label style="font-size:24px;">{{$title}}</label>
</div>

<div class="done-request-tabs">
 <a href="{{ action('ReqDoneController@index') }}" class="btn btn-sm {{ !$formP4No7 ? 'btn-primary' : 'btn-default' }}">All Request</a>
 <a href="{{ action('ReqDoneController@form_p4no7') }}" class="btn btn-sm {{ $formP4No7 ? 'btn-primary' : 'btn-default' }}">Form P4 No. 7</a>
</div>

<form method="GET" action="{{ request()->url() }}" class="well well-sm done-request-filters">
	<div class="row">
		<div class="col-md-6 col-sm-12">
			<label for="done-search">Cari request</label>
			<input type="text" id="done-search" name="search" class="form-control" value="{{ $search }}" placeholder="ID, pemohon, dept, atau plant">
		</div>
		<div class="col-md-3 col-sm-6">
			<label for="done-dept">Dept</label>
			<select id="done-dept" name="dept" class="form-control">
				<option value="">Semua dept</option>
				@foreach($filterOptions['departments'] as $optionDept)
				<option value="{{ $optionDept }}" {{ $dept === $optionDept ? 'selected' : '' }}>{{ $optionDept }}</option>
				@endforeach
			</select>
		</div>
		<div class="col-md-3 col-sm-6">
			<label for="done-plant">Plant</label>
			<select id="done-plant" name="plant" class="form-control">
				<option value="">Semua plant</option>
				@foreach($filterOptions['plants'] as $optionPlant)
				<option value="{{ $optionPlant }}" {{ $plant === $optionPlant ? 'selected' : '' }}>{{ $optionPlant }}</option>
				@endforeach
			</select>
		</div>
	</div>
	<div class="row">
		<div class="col-md-3 col-sm-6">
			<label for="done-type">Jenis request</label>
			<select id="done-type" name="type" class="form-control" {{ $formP4No7 ? 'disabled' : '' }}>
				<option value="">Semua jenis</option>
				<option value="form_p4-no7" {{ $type === 'form_p4-no7' ? 'selected' : '' }}>P4 No. 7</option>
				<option value="form_p4-no8" {{ $type === 'form_p4-no8' ? 'selected' : '' }}>P4 No. 8</option>
				<option value="form_p4-no9" {{ $type === 'form_p4-no9' ? 'selected' : '' }}>P4 No. 9</option>
				<option value="form_change-folder" {{ $type === 'form_change-folder' ? 'selected' : '' }}>Change Folder</option>
				<option value="form_it-01" {{ $type === 'form_it-01' ? 'selected' : '' }}>IT Request</option>
			</select>
		</div>
		<div class="col-md-3 col-sm-6">
			<label for="done-status">Status</label>
			<select id="done-status" name="status" class="form-control">
				<option value="">Semua status</option>
				<option value="approved" {{ $status === 'approved' ? 'selected' : '' }}>Approved</option>
				<option value="uploaded" {{ $status === 'uploaded' ? 'selected' : '' }}>Uploaded</option>
			</select>
		</div>
		<div class="col-md-3 col-sm-6">
			<label for="done-date-from">Tanggal request dari</label>
			<input type="date" id="done-date-from" name="date_from" class="form-control" value="{{ $dateFrom }}">
		</div>
		<div class="col-md-3 col-sm-6">
			<label for="done-date-to">Sampai</label>
			<input type="date" id="done-date-to" name="date_to" class="form-control" value="{{ $dateTo }}">
		</div>
	</div>
	<div class="done-request-filter-actions">
		<button type="submit" class="btn btn-primary">Terapkan filter</button>
		<a href="{{ request()->url() }}" class="btn btn-default">Reset</a>
	</div>
</form>

<style>
	.done-request-tabs { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:14px; }
	.done-request-filters { padding:16px; }
	.done-request-filters .row + .row { margin-top:12px; }
	.done-request-filters label { display:block; margin-bottom:6px; font-size:14px; }
	.done-request-filter-actions { margin-top:14px; text-align:right; }
	.done-request-filter-actions .btn + .btn { margin-left:6px; }
	@media (max-width:767px) {
		.done-request-filters [class*="col-"] { margin-bottom:12px; }
		.done-request-filters .row + .row { margin-top:0; }
		.done-request-filter-actions { display:flex; gap:8px; }
		.done-request-filter-actions .btn { flex:1; margin:0 !important; }
	}
</style>

<table  class="table table-bordered" id='mt' width='100%' height="" data-toggle="dataTable" data-form="deleteForm">
		<thead>
		<tr >
			<th style="color:white;" bgcolor="#666666"  width='70'>Req ID</th>
			<th style="color:white;" bgcolor="#666666" width='200'>Date</th>
			<th style="color:white;" bgcolor="#666666" width='90'>Req By</th>
			<th style="color:white;" bgcolor="#666666" width='200'>Dept</th>
      <th style="color:white;" bgcolor="#666666" width='200'>Plant</th>
      <th style="color:white;" bgcolor="#666666" width='200'>Req Type</th>
      <th style="color:white;" bgcolor="#666666" width='300'>Status</th>
      <th style="color:white;" bgcolor="#666666" width='200'>Action</th>
		</tr>
		</thead>
		<tbody >
			@php  $no = ($reqs->currentpage()-1)* $reqs->perpage() + 1;  @endphp
			@foreach($reqs as $req)

			<tr bgcolor="#fff" >
			<td align='center'>{{$req['id']}}</td>
			<td align='center'>{{$req['date_request']}}</td>
			<td align='center'>{{$req['reqby']}}</td>
      <td align='center'>{{$req['dept']}}</td>
      <td align='center'>{{$req['plant']}}</td>
      <td align='center'>{{$req['type']}}</td>
      <td align='center' <?php 	if (  $req['status']== 'approved') echo "bgcolor='#8bf76b'"; elseif (  $req['status']== 'waiting') echo "bgcolor='#f7c86b'"; elseif (  $req['status']== 'uploaded') echo "bgcolor='#b3d9ff'"; else echo "bgcolor='#cccccc'"?>>
				<?php if ($req['status']== 'uploaded') echo "Uploaded to IPSystem<br>";
							if ($req['approval1_date']!= null) echo "Approved by <b>".$req->approval1."</b> ".date('Y-m-d', strtotime($req->approval1_date))."<br>";
							if ($req['approval2_date']!= null) echo "Approved by <b>".$req->approval2."</b> ".date('Y-m-d', strtotime($req->approval2_date))."<br>";
							if ($req['approval_final_date']!= null) echo "Approved by <b>".$req->approval_final."</b> ".date('Y-m-d', strtotime($req->approval_final_date))."<br>";
							if ($req['approval_mr_date']!= null) echo "Approved by MR <b>".$req->approval_mr."</b> ".date('Y-m-d', strtotime($req->approval_mr_date))."<br>";
							//if ($req['approval1']== null || $req['approval1_date']== null || $req['approval2']== null || $req['approval2_date']== null ||$req['approval_final']== null || $req['approval_final_date']== null)echo "waiting<br>";
							if ($req['status']=='waiting') echo "Waiting<br>";
							if ($req['status']=='waiting' && $req['approval1']!= null && $req['approval1_date']== null) echo "Approval 1 "."<b>$req->approval1</b><br>";
							if ($req['status']=='waiting' && $req['approval2']!= null && $req['approval2_date']== null) echo "Approval 2 "."<b>$req->approval2</b><br>";
							if ($req['status']=='waiting' && $req['approval_final']!== null && $req['approval_final_date']== null) echo "Approval Final "."<b>$req->approval_final</b>";
							if ($req['status']=='waiting' && $req['approval_mr']!== null && $req['approval_mr_date']== null) echo "Approval MR "."<b>$req->approval_mr</b>";
							if ($req['status']=='reject') echo "Rejected<br><b>".$req['reject_by']."</b> on ".$req['reject_date']." reason <b>".$req['reject_rmk']."</b>";

			 ?> </td>
			<td align='center' width='10%'>
			@if($req['type']=='form_p4-no7' && $req['status'] != 'uploaded') <a href='{{action('ReqDoneController@uploaded', $req['id'])}} ' class='btn btn-primary btn-xs' >Upload</a> @endif
			<a href='{{action('ReqHistoryController@prints', $req['id'])}} ' class='btn btn-success btn-xs' target="_blank">Print</a>
			</td>
			</tr>

			@php $no++; @endphp
			@endforeach

			</tbody>
			</table>
		{{ $reqs->links() }}

</div>
@endsection
