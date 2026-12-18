@extends('layouts.admin')

@section('title', 'Edit Device')
@section('page_title', 'Edit Device')

@section('content')
    @include('devices.form', ['device' => $device])
@endsection
