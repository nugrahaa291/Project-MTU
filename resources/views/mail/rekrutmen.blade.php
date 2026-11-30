<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>PT MTU</title>
</head>
<body style="margin: 0; padding: 24px 12px; background-color: #f3f4f6; color: #374151; font-family: Arial, Helvetica, sans-serif;">
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
        <tr>
            <td align="center">
                <table role="presentation" width="600" cellpadding="0" cellspacing="0" style="width: 100%; max-width: 600px; background-color: #ffffff; border: 1px solid #e5e7eb; border-radius: 6px;">
                    <tr>
                        <td align="center" style="padding: 24px; color: #303139; font-size: 20px; font-weight: 700;">
                            <a href="{{ config('app.url') }}" style="color: #303139; text-decoration: none;">PT MTU</a>
                        </td>
                    </tr>
                    <tr>
                        <td style="padding: 8px 32px 32px;">
                            <h1 style="margin: 0 0 20px; color: #303139; font-size: 20px;">{{ $greeting ?: 'Yth. Pelamar,' }}</h1>
                            @foreach ($introLines as $line)
                                <p style="margin: 0 0 14px; font-size: 15px; line-height: 1.6;">{{ $line }}</p>
                            @endforeach

                            @if (! empty($statusLamaran))
                                @php
                                    $statusStyle = match ($warnaStatus) {
                                        'green' => ['background' => '#dcfce7', 'border' => '#16a34a', 'text' => '#166534'],
                                        'red' => ['background' => '#fee2e2', 'border' => '#dc2626', 'text' => '#991b1b'],
                                        default => ['background' => '#f3f4f6', 'border' => '#6b7280', 'text' => '#374151'],
                                    };
                                @endphp
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 20px 0;">
                                    <tr>
                                        <td style="padding: 12px 16px; background-color: {{ $statusStyle['background'] }}; border-left: 4px solid {{ $statusStyle['border'] }}; color: {{ $statusStyle['text'] }};">
                                            <strong>Status lamaran Anda</strong><br>
                                            {{ $statusLamaran }}
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @if (! empty($actionText))
                                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin: 24px 0;">
                                    <tr>
                                        <td align="center">
                                            <a href="{{ $actionUrl }}" target="_blank" rel="noopener" style="display: inline-block; padding: 12px 20px; border: 1px solid #303139; border-radius: 5px; background-color: #303139; color: #ffffff; font-size: 15px; font-weight: 600; text-align: center; text-decoration: none;">
                                                {{ $actionText }}
                                            </a>
                                        </td>
                                    </tr>
                                </table>
                            @endif

                            @foreach ($outroLines as $line)
                                <p style="margin: 0 0 14px; font-size: 15px; line-height: 1.6;">{{ $line }}</p>
                            @endforeach

                            @if (! empty($salutation))
                                <p style="margin: 24px 0 0; font-size: 15px; line-height: 1.6;">{{ $salutation }}</p>
                            @endif

                            @if (! empty($actionText))
                                <p style="margin: 24px 0 0; color: #6b7280; font-size: 12px; line-height: 1.5;">
                                    Jika tombol tidak dapat dibuka, salin dan tempel tautan berikut ke peramban:<br>
                                    <a href="{{ $actionUrl }}" style="color: #4b5563; word-break: break-all;">{{ $displayableActionUrl }}</a>
                                </p>
                            @endif
                        </td>
                    </tr>
                    <tr>
                        <td align="center" style="padding: 20px 24px; border-top: 1px solid #e5e7eb; color: #6b7280; font-size: 12px;">
                            © {{ date('Y') }} PT MTU. Hak cipta dilindungi.
                        </td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>
</body>
</html>
