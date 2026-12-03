<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="referrer" content="strict-origin-when-cross-origin">
    <title>Login SSO</title>
    <link rel="icon" href="{{ asset('images/logo.svg') }}">
    <link rel="stylesheet" href="{{ asset('css/tailwind.css') }}?v={{ filemtime(public_path('css/tailwind.css')) }}">
</head>
<body class="grid min-h-screen place-items-center bg-gradient-to-br from-slate-50 via-brand-50/40 to-slate-100 p-6 text-slate-900">
    <main class="w-full max-w-[440px] rounded-2xl border border-brand-200/70 border-t-4 border-t-brand-600 bg-white p-8 shadow-xl shadow-slate-900/5">
        <div class="mb-5 flex items-center gap-3">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-brand-100 bg-brand-50 p-1.5">
                <img src="{{ asset('images/spil_logo.svg') }}" alt="Logo SPIL" width="30" height="30" class="h-7 w-7 object-contain">
            </div>
            <div class="min-w-0">
                <span class="block truncate text-sm font-bold text-slate-900">SPIL Fleet Portal</span>
                <span class="block truncate text-xs text-slate-500">Bunker &amp; Maritime</span>
            </div>
        </div>

        <h1 class="mb-2.5 text-2xl font-bold text-slate-900">Masuk ke Bunker Dashboard</h1>
        <p class="text-sm leading-relaxed text-slate-500">
            Aplikasi ini menggunakan Single Sign-On portal perusahaan. Gunakan akun SSO Anda untuk membuka dashboard.
        </p>

        @if ($ssoError)
            <div role="alert" class="mt-5 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800">
                {{ $ssoError }}
            </div>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <a href="{{ route('sso.redirect', ['client_id' => $clientId]) }}"
               class="inline-flex items-center justify-center rounded-full bg-brand-600 px-5 py-3 text-sm font-semibold text-white transition hover:-translate-y-0.5 hover:bg-brand-700 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                Login dengan SSO
            </a>

            @if ($devBypassEnabled)
                <form method="POST" action="{{ route('sso.dev-bypass') }}">
                    @csrf
                    <button type="submit"
                            class="inline-flex items-center justify-center rounded-full border border-brand-200 bg-brand-50 px-5 py-3 text-sm font-semibold text-brand-800 transition hover:-translate-y-0.5 hover:bg-brand-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-600">
                        Masuk mode local dev
                    </button>
                </form>
            @endif
        </div>

        <p class="mt-5 text-xs text-slate-500">
            Client ID terdaftar: <strong class="font-semibold text-slate-700">{{ $clientId ?: 'belum dikonfigurasi' }}</strong>
        </p>

        @if ($devBypassEnabled)
            <p class="mt-2 text-xs text-slate-500">
                Bypass local aktif hanya untuk environment <strong class="font-semibold text-slate-700">local</strong>.
            </p>
        @endif
    </main>

    @if ($shouldAutoRedirect && $clientId)
        <script>
            window.location.replace(@json(route('sso.redirect', ['client_id' => $clientId])));
        </script>
    @endif
</body>
</html>
