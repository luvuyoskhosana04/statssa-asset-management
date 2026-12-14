@extends('layouts/default')
@push('css')
@if (($tab ?? null) === 'analytics')
<link rel="stylesheet" href="{{ asset('css/dashboard-reference.css') }}?v=59">
@endif
<link rel="stylesheet" href="{{ asset('css/projects.css') }}?v=34">
@endpush
