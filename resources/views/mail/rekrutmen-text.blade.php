PT MTU

{{ $greeting ?: 'Yth. Pelamar,' }}

@foreach ($introLines as $line)
{{ $line }}
@endforeach

@if (! empty($statusLamaran))
Status lamaran Anda: {{ $statusLamaran }}
@endif

@foreach ($outroLines as $line)
{{ $line }}
@endforeach

@if (! empty($salutation))
{{ $salutation }}
@endif

@if (! empty($actionText))
{{ $actionText }}: {{ $displayableActionUrl }}
@endif

© {{ date('Y') }} PT MTU. Hak cipta dilindungi.
