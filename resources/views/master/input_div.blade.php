@extends('layouts.app')

@section('content')
<div class="container">

	@if (Auth::check())
	@include('sweet::alert')
	<div>
		<label style="font-size:24px;">Input Division</label>
	</div>

	<div class="well well-sm">
		@if (Session::has('data'))
		<div class="alert alert-danger">
			{{ Session::get('data')}}
		</div>
		@endif

		@if ($message = Session::get('success'))
		<div class="custom-alerts alert alert-success fade in">
			<button type="button" class="close" data-dismiss="alert" aria-hidden="true"></button>
			{!! $message !!}
		</div>
		<?php Session::forget('success'); ?>
		@endif
		<form class="form-horizontal" method='post' action='input_div'>
			{{csrf_field()}}

			<div class="form-group">
				<label for="inputEmail3" class="col-sm-2 control-label">Dept Number *</label>
				<div class="col-sm-4">
					<input type="text" class="form-control" id='div_no' name='div_no' placeholder="" value="{{ old('email') }}" required>
				</div>
			</div>

			<div class="form-group">
				<label for="inputEmail3" class="col-sm-2 control-label">Dept ID *</label>
				<div class="col-sm-4">
					<input type="text" class="form-control" id='div_id' name='div_id' placeholder="" value="{{ old('email') }}" required>
				</div>
			</div>
			<div class="form-group">
				<label for="inputPassword3" class="col-sm-2 control-label">Description *</label>
				<div class="col-sm-4">
					<textarea class="form-control" rows="3" name="desc" id="desc" required>{{ old('email') }}</textarea>
				</div>
			</div>
			<div class="form-group">
				<label for="inputEmail3" class="col-sm-2 control-label">Plant *</label>
				<div class="col-sm-4">
					<select id='plant' name='plant' class='form-control' required>
						<option value=''>- select -&nbsp;</option>
						@foreach($plants as $plant)
						<option value='{{$plant['PLANTID']}}'>{{$plant['PLANTID']}} &nbsp;</option>
						@endforeach
					</select>
				</div>

			</div>
			<div class="form-group">
				<div class="col-sm-offset-2 col-sm-10">
					<button type="submit" class="btn btn-sm btn-primary">Save</button>
				</div>
				<div class="col-sm-offset-2 col-sm-10">
					<p style="font-size:10px;padding-top:10px;">* must be filled</p>
				</div>
			</div>

		</form>
	</div>

	<form method="GET" action="{{ route('input_div') }}" class="well well-sm master-list-filters">
		<div class="master-list-filter-row">
			<div class="master-list-filter-field">
				<label for="division-search">Cari Division</label>
				<input type="text" id="division-search" name="search" class="form-control" value="{{ $search }}" placeholder="Nomor, ID, atau deskripsi division">
			</div>
			<div class="master-list-filter-select">
				<label for="division-plant">Plant</label>
				<select id="division-plant" name="plant" class="form-control">
					<option value="">Semua plant</option>
					@foreach($plants as $plantOption)
					<option value="{{ $plantOption->PLANTID }}" {{ $plant === $plantOption->PLANTID ? 'selected' : '' }}>{{ $plantOption->PLANTID }}</option>
					@endforeach
				</select>
			</div>
			<div class="master-list-filter-actions">
				<button type="submit" class="btn btn-primary">Terapkan filter</button>
				<a href="{{ route('input_div') }}" class="btn btn-default">Reset</a>
			</div>
		</div>
	</form>
	<style>
		.master-list-filters { padding:16px; margin-bottom:15px; }
		.master-list-filters label { display:block; margin-bottom:6px; font-size:14px; }
		.master-list-filter-row { display:flex; align-items:flex-end; gap:12px; }
		.master-list-filter-field { flex:2 1 360px; min-width:220px; }
		.master-list-filter-select { flex:1 1 200px; min-width:180px; }
		.master-list-filter-actions { display:flex; flex:0 0 auto; gap:8px; }
		@media (max-width:767px) {
			.master-list-filter-row { align-items:stretch; flex-direction:column; }
			.master-list-filter-field, .master-list-filter-select { width:100%; min-width:0; }
			.master-list-filter-actions .btn { flex:1; }
		}
	</style>

	<table class="table table-bordered" id='mt' width='100%' height="" data-toggle="dataTable" data-form="deleteForm">
		<thead>
			<tr>
				<th style="color:white;" bgcolor="#666666" width='40'>Nr.</th>
				<th style="color:white;" bgcolor="#666666" width='200'>Dept. No</th>
				<th style="color:white;" bgcolor="#666666" width='200'>Dept. ID</th>
				<th style="color:white;" bgcolor="#666666">Description</th>
				<th style="color:white;" bgcolor="#666666" width='150'>Plant</th>
				<th style="color:white;" bgcolor="#666666" width='200'>Action</th>
			</tr>
		</thead>
		<tbody>
			@php $no = ($divs->currentpage()-1)* $divs->perpage() + 1; @endphp
			@foreach($divs as $div)

			<tr bgcolor="#fff">
				<td align='center'>{{$no}}</td>
				<td align='center'>{{$div['DIVNO']}}</td>
				<td align='center'>{{$div['DIVID']}}</td>
				<td align='center'>{{$div['DIVDESC']}}</td>
				<td align='center'>{{$div['PLANT']}}</td>
				<td align='center' width='10%'>
					<span style="float:left;"><a href='{{action('DivController@edit', $div['DIVNO'])}} ' class='btn btn-success btn-xs'>edit</a></span> |
					<span style="float:right;">
						{!!Form::open(['action' => ['DivController@destroy', $div['DIVNO']], 'method' => 'POST', 'class' => 'form-delete' ])!!}
						{!!Form::hidden('_method', 'DELETE')!!}
						{!!Form::hidden('id', $div['DIVNO']) !!}
						{!!Form::submit('Delete', ['class' => 'btn btn-danger btn-xs delete' , 'name' => 'delete_modal'])!!}
						{!!Form::close()!!}
					</span>

				</td>
			</tr>

			@php $no++; @endphp
			@endforeach

		</tbody>
	</table>
	{{ $divs->links() }}


	@else
	<h3>You need to log in. <a href="login">Click here to login</a></h3>
	@endif

</div>

<div class="modal" id="confirm">
	<div class="modal-dialog">
		<div class="modal-content">
			<div class="modal-header">
				<button type="button" class="close" data-dismiss="modal" aria-hidden="true">×</button>
				<h4 class="modal-title">Delete Confirmation</h4>
			</div>
			<div class="modal-body">
				<p>Are you sure you, want to delete ?</p>
			</div>
			<div class="modal-footer">
				<button type="button" class="btn btn-sm btn-primary" id="delete-btn">Delete</button>
				<button type="button" class="btn btn-sm btn-default" data-dismiss="modal">Cancel</button>
			</div>
		</div>
	</div>
</div>

<script>
	$(document).ready(function() {
		$('table[data-form="deleteForm"]').on('click', '.form-delete', function(e) {
			e.preventDefault();
			var $form = $(this);
			$('#confirm').modal({
					backdrop: 'static',
					keyboard: false
				})
				.on('click', '#delete-btn', function() {
					$form.submit();
				});
		});
	});
</script>

@endsection
