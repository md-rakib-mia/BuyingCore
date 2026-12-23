@extends('layouts.admin')

@section('title', 'Security')
@section('heading', 'Security')

@section('content')
    @php
        $qrSvg = null;
        if (! empty($setupUri) && class_exists(\BaconQrCode\Writer::class)) {
            $renderer = new \BaconQrCode\Renderer\ImageRenderer(
                new \BaconQrCode\Renderer\RendererStyle\RendererStyle(220, 2),
                new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
            );
            $qrSvg = (new \BaconQrCode\Writer($renderer))->writeString($setupUri);
        }

        $initialStep = $errors->has('code') ? 2 : 1;
    @endphp

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="bc-card">
                <div class="card-header-bc">Two-factor sign-in</div>
                <div class="p-3">
                    @if ($recoveryCodes)
                        <div class="alert alert-warning">
                            <strong>Save these recovery codes now.</strong> Each works once if you lose your phone. They are shown only this one time; store them somewhere safe (a password manager or a printed copy).
                            <ul class="font-monospace mt-2 mb-0 list-unstyled">
                                @foreach ($recoveryCodes as $code)
                                    <li>{{ $code }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    @if ($enabled)
                        <p>
                            <span class="badge text-bg-success">On</span>
                            Signing in needs a code from your authenticator app. You have <strong>{{ $remaining }}</strong> unused recovery code(s).
                        </p>

                        <h6 class="mt-4">New recovery codes</h6>
                        <form method="POST" action="{{ route('admin.security.recovery-codes') }}" class="mb-4" data-confirm="Create new recovery codes? The old ones stop working.">
                            @csrf
                            <x-field name="password" label="Your password" type="password" :required="true" autocomplete="current-password" maxlength="255" id="rc-password" />
                            <button type="submit" class="btn btn-outline-primary btn-sm">Create new recovery codes</button>
                        </form>

                        @unless ($required)
                            <h6>Turn off</h6>
                            <form method="POST" action="{{ route('admin.security.disable') }}" data-confirm="Turn off two-factor sign-in?">
                                @csrf
                                @method('DELETE')
                                <x-field name="password" label="Your password" type="password" :required="true" autocomplete="current-password" maxlength="255" id="off-password" />
                                <x-field name="code" label="Current code or recovery code" :required="true" maxlength="32" autocomplete="one-time-code" id="off-code" />
                                <button type="submit" class="btn btn-outline-danger btn-sm">Turn off two-factor sign-in</button>
                            </form>
                        @else
                            <p class="small text-muted mb-0">Your organisation requires two-factor sign-in, so it cannot be turned off here. If you lose your phone, use a recovery code or ask the Owner Admin to reset it.</p>
                        @endunless

                    @elseif ($pendingSecret)
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="badge text-bg-warning">Setup not finished</span>
                            <span class="small text-muted" id="twofa-step-indicator">Step {{ $initialStep }} of 2</span>
                        </div>

                        <div id="twofa-step-1" @if ($initialStep === 2) class="d-none" @endif>
                            <h6 class="fw-semibold">Step 1: Scan QR code in your authenticator app</h6>
                            <p class="small text-muted mb-3">
                                Open Google Authenticator, Microsoft Authenticator, Aegis, or 2FAS and scan the QR code below.
                            </p>

                            <div class="text-center p-3 border rounded bg-white mb-3">
                                @if ($qrSvg)
                                    <div class="d-inline-block" aria-label="Two-factor setup QR code">{!! $qrSvg !!}</div>
                                @else
                                    <div class="alert alert-info mb-0 small text-start">
                                        <strong>QR renderer not installed yet:</strong> Run <code>composer require bacon/bacon-qr-code</code> on the server to display the QR image, or enter the setup key manually below.
                                    </div>
                                @endif
                            </div>

                            <div class="mb-3">
                                <div class="small text-muted mb-1">Cannot scan? Enter this time-based setup key manually (Account: BuyingCore):</div>
                                <div class="p-2 bg-body-secondary rounded font-monospace fs-6 text-break user-select-all">
                                    {{ trim(chunk_split($pendingSecret, 4, ' ')) }}
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-primary" data-twofa-step="2">
                                    Next: Enter 6-digit code &rarr;
                                </button>

                                @if (Route::has('admin.security.cancel'))
                                    <form method="POST" action="{{ route('admin.security.cancel') }}" class="d-inline" data-confirm="Cancel two-factor setup?">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-outline-secondary">Cancel</button>
                                    </form>
                                @endif
                            </div>
                        </div>

                        <div id="twofa-step-2" @if ($initialStep === 1) class="d-none" @endif>
                            <h6 class="fw-semibold">Step 2: Confirm with the 6-digit code</h6>
                            <p class="small text-muted mb-3">
                                Enter the 6-digit code currently shown in your authenticator app to activate two-factor sign-in.
                            </p>

                            <form method="POST" action="{{ route('admin.security.confirm') }}">
                                @csrf
                                <x-field
                                    name="code"
                                    label="6-digit verification code"
                                    :required="true"
                                    inputmode="numeric"
                                    maxlength="10"
                                    autocomplete="one-time-code"
                                    placeholder="e.g. 123456"
                                    id="confirm-code"
                                />
                                <div class="d-flex flex-wrap gap-2 mt-2">
                                    <button type="submit" class="btn btn-primary">Verify &amp; Turn on 2FA</button>
                                    <button type="button" class="btn btn-outline-secondary" data-twofa-step="1">&larr; Back to QR code</button>
                                </div>
                            </form>
                        </div>

                        <hr class="my-4">

                        <details class="small">
                            <summary class="text-muted">Need a new setup key?</summary>
                            <form method="POST" action="{{ route('admin.security.start') }}" class="mt-2" data-confirm="Create a new setup key? The old QR code will stop working.">
                                @csrf
                                <x-field name="password" label="Confirm your password" type="password" :required="true" autocomplete="current-password" maxlength="255" id="restart-password" />
                                <button type="submit" class="btn btn-outline-secondary btn-sm">Generate a new QR &amp; key</button>
                            </form>
                        </details>
                        <p class="small text-muted mt-3 mb-0">Keep your setup key private. Anyone with this key can generate valid login codes.</p>

                    @else
                        <p>
                            <span class="badge text-bg-secondary">Off</span>
                            @if ($required)
                                Your organisation requires two-factor sign-in. Set it up now to continue.
                            @else
                                Adds a 6-digit code from your phone to every sign-in. Strongly recommended for admin accounts.
                            @endif
                        </p>
                        <form method="POST" action="{{ route('admin.security.start') }}">
                            @csrf
                            <x-field name="password" label="Your password" type="password" :required="true" autocomplete="current-password" maxlength="255" id="start-password" help="Needed to start setup." />
                            <button type="submit" class="btn btn-primary">Set up two-factor sign-in</button>
                        </form>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection