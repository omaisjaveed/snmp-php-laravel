@extends('layouts.admin')

@section('title', 'Add Device')
@section('page_title', 'Add Device')

@section('content')
    @include('devices.form', ['device' => new \App\Models\Device()])
@endsection
