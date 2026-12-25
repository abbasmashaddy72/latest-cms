@extends ('errors.minimal')

@section ('title', __('blade.too_many_requests'))
@section ('code', '429')
@section ('message', __('blade.too_many_requests'))
