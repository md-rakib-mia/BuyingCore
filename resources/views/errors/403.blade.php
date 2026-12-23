<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Access denied | BuyingCore</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="{{ asset('css/app.css') }}">
</head>
<body class="bc-body d-flex flex-column min-vh-100">
<main class="flex-grow-1 d-flex align-items-center py-5">
    <div class="container" style="max-width: 560px;">
        <div class="bc-card p-4 p-md-5 text-center">
            <div class="fw-bold fs-5 mb-3" style="color: var(--bc-primary-dark);">Buying<span style="color: var(--bc-accent);">Core</span></div>
            <div class="display-3 fw-bold text-primary mb-2">403</div>
            <h1 class="h4 mb-3">You do not have access to this page</h1>
            <p class="text-muted mb-4">Your account is not allowed to open this page. If you think this is a mistake, please contact the administrator.</p>
            <div class="d-flex flex-column flex-sm-row gap-2 justify-content-center">
                <a href="{{ url('/') }}" class="btn btn-primary">Back to home</a>
                <a href="{{ url('/track') }}" class="btn btn-outline-primary">Track an order</a>
            </div>
        </div>
    </div>
</main>
</body>
</html>
