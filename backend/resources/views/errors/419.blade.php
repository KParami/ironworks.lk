@extends('errors.layout')
@section('code', '419')
@section('title', __('site.err_419_t'))
@section('message', __('site.err_419_b'))
@section('extra')<a class="btn l" href="/sign-in">{{ __('site.sign_in') }}</a>@endsection
