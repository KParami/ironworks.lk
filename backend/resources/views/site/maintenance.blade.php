@extends('site.layout')
@section('title', __('site.maintenance_title'))
@section('noindex', '1')
@section('content')
@php($msg = $site['maintenance.message'][app()->getLocale()] ?? ($site['maintenance.message']['en'] ?? ''))
<div class="narrow card" role="status">
  <h1>{{ __('site.maintenance_title') }}</h1>
  <p>{{ $msg !== '' ? $msg : __('site.maintenance_body') }}</p>
</div>
@endsection
