<!doctype html>
<html lang="{{ mira_setting('site.locale', 'en') }}">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="robots" content="noindex,nofollow">
  <meta http-equiv="refresh" content="1;url={{ $url }}">
  <title>Redirecting to {{ $gateway->name }} &middot; {{ mira_brand('name', 'Mira') }}</title>
  <link rel="stylesheet" href="{{ mira_asset('css/app.css') }}">
</head>
<body class="bg-canvas">
  <main class="flex min-h-screen items-center justify-center px-4 py-10">
    <div class="card w-full max-w-md">
      <div class="card-body text-center">
        <span class="empty-icon mx-auto"><i data-lucide="shield-check" class="size-5"></i></span>
        <h1 class="mt-4 text-[18px] font-semibold tracking-[-0.02em] text-ink">Redirecting to {{ $gateway->name }}</h1>
        <p class="mt-2 text-[12.5px] leading-relaxed text-muted">Payment <span class="font-mono">{{ $payment->reference }}</span> is ready. Complete the payment on the secure gateway page. Your plan activates only after the gateway confirms the payment.</p>
        <a href="{{ $url }}" class="btn btn-primary btn-sm mt-5 w-full" rel="noopener">Continue to {{ $gateway->name }}</a>
        <a href="{{ route('dashboard.usage') }}" class="link mt-4 inline-block text-[12px]">Return to billing</a>
      </div>
    </div>
  </main>
  <script>window.setTimeout(function () { window.location.assign(@json($url)); }, 300);</script>
</body>
</html>
