<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>FlowMailX campaign message</title>
</head>
<body style="margin:0;background:#f4f6fb;color:#263247;font-family:Arial,sans-serif">
    <main style="max-width:640px;margin:32px auto;padding:32px;background:#fff;border:1px solid #e8ebf2;border-radius:12px">
        <div style="font-size:14px;font-weight:bold;color:#6253d5;margin-bottom:24px">{{ $organizationName }}</div>
        @php
            $messageBody = e($body);
        @endphp
        @foreach ($inlineImages as $index => $inlineImage)
            @php
                $contentId = $message->embed(\Illuminate\Support\Facades\Storage::disk('local')->path($inlineImage->disk_path));
                $marker = e('[[inline-image-' . ($index + 1) . ']]');
                $imageTag = '<img src="' . e($contentId) . '" alt="' . e($inlineImage->original_name) . '" style="display:block;max-width:100%;height:auto;margin:16px 0">';
                $messageBody = str_replace($marker, $imageTag, $messageBody);
            @endphp
        @endforeach
        <div style="font-size:15px;line-height:1.75;white-space:normal">{!! nl2br($messageBody) !!}</div>
        <hr style="border:0;border-top:1px solid #e8ebf2;margin:28px 0 16px">
        <p style="font-size:11px;line-height:1.6;color:#788398">You are receiving this message from {{ $organizationName }} because you have a relationship with this organization. <a href="{{ $unsubscribeUrl }}" style="color:#6253d5">Unsubscribe from marketing email</a>.</p>
    </main>
</body>
</html>
