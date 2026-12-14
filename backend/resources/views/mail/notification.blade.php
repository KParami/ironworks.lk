{{-- Plain-text email: our own generated links are printed raw so & is not turned into &amp;. --}}
{{ $line }}

{{ __('site.email_open') }}: {!! $open !!}

—
{{ __('site.email_why') }}
{{ __('site.email_stop') }}: {!! $stop !!}
