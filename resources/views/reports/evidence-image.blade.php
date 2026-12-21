<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: {{ $pageW ?? 186 }}mm {{ $pageH ?? 214 }}mm; margin: 0; }
        html, body { margin: 0; padding: 0; width: 100%; height: 100%; overflow: hidden; }
        img { width: 100%; height: 100%; display: block; }
    </style>
</head>
<body>
    <img src="{{ $imageUri }}" alt="Uploaded supporting evidence">
</body>
</html>
