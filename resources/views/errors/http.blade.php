<!doctype html>
<html lang="bn">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>{{ $status }} · {{ $title }} · Mis Loan</title>
    <link rel="stylesheet" href="/css/error-page.css">
</head>
<body style="margin: 0">
    <main class="mis-error">
        <section class="mis-error-card" aria-labelledby="error-title">
            <img src="/icons/logo.png" alt="Mis Loan" width="72" height="70">
            <p class="mis-error-code">HTTP {{ $status }}</p>
            <h1 id="error-title">{{ $title }}</h1>
            <p class="mis-error-message">{{ $message }}</p>
            <nav aria-label="পরবর্তী পদক্ষেপ">
                @if ($action)
                    <a href="{{ $action['href'] }}">{{ $action['label'] }}</a>
                @endif
                <a href="/">মূল পেজে ফিরুন</a>
            </nav>
        </section>
    </main>
</body>
</html>
