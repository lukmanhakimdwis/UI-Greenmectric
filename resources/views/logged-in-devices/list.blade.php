@extends('adminlte::page')
@section('title', 'Permissions')
@section('content_header')
    <h1 class="m-0 text-dark"></h1>
@stop
@section('content')
<div class="row">
    <div class="col-12">
        <div class="card">
			<div class="card-header d-flex justify-content-between">
				Currently Logged In Devices
				@if(count($devices) > 1)
				<form action="{{ route('logged-in-devices.logoutAll') }}" method="POST" style="display:inline;">
					@csrf
					<button type="submit" class="btn btn-danger">Remove All Devices</button>
				</form>
				@else
				<button type="button" class="btn btn-danger" disabled>Remove All Devices</button>
				@endif
			</div>
            <div class="card-body">
			
			
			<table class="table  table-hover">
			  <thead class="thead-dark">
				<tr>
				  <th>Device</th>
				  <th>IP</th>
				  <th style="width:12%" >Last Activity</th>
				  <th style="width:12%" >Actions</th>
				</tr>
			  </thead>
			  <tbody>
				@foreach ($devices as $device)
				<tr>
				  <td>{{ $device->user_agent }}</td>
				  <td>{{ $device->ip_address }}</td>
				  <td>{{ Carbon\Carbon::parse($device->last_activity)->diffForHumans() }}</td>
				  @if ($current_session_id == $device->id)
				  <td><button type="button" :disabled="true" class="btn btn-primary">This Device</button></td>
				  @else
				  <td>
					<form action="{{ route('logged-in-devices.logoutSpecific', $device->id) }}" method="POST" style="display:inline;">
						@csrf
						<button type="submit" class="btn btn-danger">Remove</button>
					</form>
				  </td>
				  @endif
				</tr>
				@endforeach
			  </tbody>
			</table>	
			
			
			
			</div>
        </div>
    </div>
</div>
@stop