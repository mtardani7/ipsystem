@extends('layouts.app')

@section('content')
<div class="container home-viewlist-page">

@if (Session::has('data'))
<div class="alert alert-danger">{{ Session::get('data') }}</div>
@endif
@if (Session::has('success'))
<div class="alert alert-success">{{ Session::get('success') }}</div>
@endif

<form method="GET" action="{{ route('home-viewlist', ['div' => $divid, 'cat' => $catid]) }}" class="well well-sm home-document-filters">
	<div class="home-document-filter-row">
		<div class="home-document-filter-search">
			<label for="document-list-search">Cari dokumen</label>
			<input type="text" id="document-list-search" name="search" class="form-control" value="{{ $search }}" placeholder="Doc ID, revisi, atau deskripsi">
		</div>
		<div class="home-document-filter-status">
			<label for="document-list-status">Status</label>
			<select id="document-list-status" name="status" class="form-control">
				<option value="ALL" {{ $status === 'ALL' ? 'selected' : '' }}>Semua status</option>
				<option value="Active" {{ $status === 'Active' ? 'selected' : '' }}>Active</option>
				<option value="Obsolete" {{ $status === 'Obsolete' ? 'selected' : '' }}>Obsolete</option>
			</select>
		</div>
		<div class="home-document-filter-actions">
			<button type="submit" class="btn btn-primary">Filter</button>
			<a href="{{ route('home-viewlist', ['div' => $divid, 'cat' => $catid]) }}" class="btn btn-default">Reset</a>
		</div>
	</div>
</form>

<!-- class="table table-bordered" -->
<table id="myTable" class="table table-bordered" width='100%' border='0' cellspacing='0' cellpadding='0'>
			<thead>
			<tr >
				<th width='' style="background-color:#666666;color:white;">Nr.</th>
				<th width='' style="background-color:#666666;color:white;;">Doc ID</th>
				<th width='' style="background-color:#666666;color:white;">Doc Revision</th>
				<th width='' style="background-color:#666666;color:white;">Description</th>
				<th width='' style="background-color:#666666;color:white;">Dept</th>
				<th width='' style="background-color:#666666;color:white;">Category</th>
				<th style="background-color:#666666;color:white;">Save Periode *)</th>
				<th style="background-color:#666666;color:white;">Sort Methode</th>
				<th style="background-color:#666666;color:white;">Eliminate Methode</th>
				<th style="background-color:#666666;color:white;">Remark</th>
				<th th width='' style="background-color:#666666;color:white;">Status</th>
				<th th width='' style="background-color:#666666;color:white;">Action</th>

			</tr>
			</thead>
			<tbody>
			@php  $no = 1;  @endphp
			@foreach($lists as $list)
			<tr bgcolor="{{ ($list['DOCSTATUS'] == 'Active') ? '#87CEFA':'#e5e5e5' }}" >
			<td >{{$no}}</td>
			<td >{{$list['DOCID']}}</td>
			<td >{{$list->DOCREV}}</td>
			<td >{{$list->DOCDESC}}</td>
			<td >{{$list->DIVID}}</td>
			<td >{{$list->CATID}}</td>
			<td >{{$list->SAVEPERIODE }}</td>
			<td >{{$list->SORTMETHODE }}</td>
			<td >{{$list->ELIMINATEMETHODE}}</td>
			<td >{{$list->DOCREM }}</td>
			<td >{{$list->DOCSTATUS }}</td>
			<td >
			<form  method="post" action="{{route('viewdoc')}}">
			 {{csrf_field()}}
			<input type="hidden" name="view_type" value="uncontrolled" />
			<input type="hidden" name="id" value="{{$list->DOCID}}" />
			<input type="hidden" name="rev" value="{{$list->DOCREV}}" />
			<input {{ ($list->DOCSTATUS == 'Active') ? '':'disabled' }}  type='submit' name='button' id='button' class='btn btn-primary btn-xs' value='View' style='none' >

			</form>
			@if (Auth::user()->custom=='admin' || Auth::user()->custom=='superuser')
			<form  method="post" action="{{route('viewdoc')}}">
			 {{csrf_field()}}
			<input type="hidden" name="view_type" value="original" />
			<input type="hidden" name="id" value="{{$list->DOCID}}" />
			<input type="hidden" name="rev" value="{{$list->DOCREV}}" />
			<input {{ ($list->DOCSTATUS == 'Active') ? '':'disabled' }}  type='submit' name='button' id='button' class='btn btn-primary btn-xs' value='View Ori' style='none' >

			</form>
			@endif
			<!--<a href='{{$list->catid}}/{{$list->id}} ' class='btn btn-success btn-xs' >edit</a>-->
			</td>
			</tr>
			@php $no++; @endphp
			@endforeach
			</tbody>
</table>

<style>
	.home-document-filters { padding:16px; margin-bottom:15px; }
	.home-document-filters label { display:block; margin-bottom:6px; font-size:14px; }
	.home-document-filter-row { display:flex; align-items:flex-end; gap:12px; }
	.home-document-filter-search { flex:1 1 auto; min-width:0; }
	.home-document-filter-status { flex:0 0 220px; }
	.home-document-filter-actions { display:flex; flex:0 0 auto; gap:8px; }
	@media (max-width:767px) {
		.home-document-filter-row { align-items:stretch; flex-direction:column; }
		.home-document-filter-status { flex:auto; width:100%; }
		.home-document-filter-actions .btn { flex:1; }
	}
	.home-viewlist-page table {
		text-align: left;
		position: relative;
		border-collapse: collapse;
	}
	.home-viewlist-page th,
	.home-viewlist-page td {
		padding: 0.25rem;
	}
	.home-viewlist-page tr.red th {
		background: red;
		color: white;
	}
	.home-viewlist-page tr.green th {
		background: green;
		color: white;
	}
	.home-viewlist-page tr.purple th {
		background: purple;
		color: white;
	}
	.home-viewlist-page th {
		background: white;
		position: sticky;
		top: 0; /* Don't forget this, required for the stickiness */
		z-index: 5;
		box-shadow: 0 2px 2px -1px rgba(0, 0, 0, 0.4);
	}
	.home-viewlist-page .form-container {
	display: flex;
	justify-content: flex-start; /* Adjust as needed */
	}

	/* .float-left {
	float: left;
	}

	.float-right {
	float: right;
	} */
</style>

<label>Note : *) atau mengacu persyaratan pelanggan</label><br>

@isset($get_masterlist)
<!-- <form method='post' action='{{ route('xls_masterlist')}}' style='float:left;margin-right:10px;'>
	 {{csrf_field()}}
	<input type="hidden" id="div" name="div" value="{{$divid}}" />
	<input type="hidden" id="cat" name="cat"  value="{{$catid}}" />
	<input type='submit' class='btn btn-xs btn-primary' id='go' name='submit' value='Get master list XLS'/>

</form>

<form method='post' action='{{ route('xls_masterlist_active')}}' style=''>
	 {{csrf_field()}}
	<input type="hidden" id="diva" name="diva" value="{{$divid}}" />
	<input type="hidden" id="cata" name="cata"  value="{{$catid}}" />
	<input type='submit' class='btn btn-xs btn-primary' id='go' name='submit' value='Get master list ACTIVE ONLY XLS'/>
</form> -->
<div class="form-container">
  <form method='post' action='{{ route('xls_masterlist')}}' class="form-inline" style="margin: 10px">
    {{ csrf_field() }}
    <input type="hidden" name="div" value="{{ $divid }}">
    <input type="hidden" name="cat" value="{{ $catid }}">
    <input type='submit' class='btn btn-xs btn-primary' value='Get master list XLS'>
  </form>
  <form method='post' action='{{ route('xls_masterlist_active')}}' class="form-inline" style="margin: 10px">
    {{ csrf_field() }}
    <input type="hidden" name="diva" value="{{ $divid }}">
    <input type="hidden" name="cata" value="{{ $catid }}">
    <input type='submit' class='btn btn-xs btn-primary' value='Get master list ACTIVE ONLY XLS'>
  </form>
</div>
@endisset
<br>
<br>
<br>
@if (strpos($catid, 'CERT') !== false)
Last cert external ID
<table>
	<tr >
	<td align='left'>DOCID</td>
	<td align='left'> &nbsp:&nbsp </td>
	<th  width='' style="background-color:#87CEFA;">{{$last_cert_id->DOCID}}</th>
	</tr>
	<tr >
	<td align='left'>REV</td>
	<td align='left'> &nbsp:&nbsp </td>
	<th  width='' style="background-color:#87CEFA;">{{$last_cert_id->DOCREV}}</th>
	</tr>
</table>
<br>
@endif

</div>
@endsection
