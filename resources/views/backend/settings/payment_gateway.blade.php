@extends('backend.layouts.main')
@section('main-container')

<div class="main-content pt-4" style="background-color: #fcfcfd;">
    <div class="breadcrumb d-flex justify-content-between align-items-center mb-3">
        <div>
            <h1 class="mr-2" style="color: #0f172a; font-weight: 700;">Payment Gateway Settings</h1>
            <ul>
                <li><a href="{{ route('admin.dashboard') }}" style="color: #2563eb;">Dashboard</a></li>
                <li><a href="{{ route('payment-gateway-settings') }}" style="color: #2563eb;">Settings</a></li>
                <li style="color: #475569;">Payment Gateways</li>
            </ul>
        </div>
        <div class="d-flex align-items-center">
            @if($isTestMode)
                <span class="badge p-2 mr-2 font-weight-bold shadow-sm" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d; font-size: 0.85rem;">
                    <i class="fa fa-flask mr-1"></i> MODE: TEST / SANDBOX
                </span>
            @else
                <span class="badge p-2 mr-2 font-weight-bold shadow-sm" style="background-color: #dcfce7; color: #166534; border: 1px solid #86efac; font-size: 0.85rem;">
                    <i class="fa fa-check-circle mr-1"></i> MODE: LIVE / PRODUCTION
                </span>
            @endif
            <span class="badge p-2 font-weight-bold shadow-sm" style="background-color: {{ $isRazorpayEnabled ? '#e0f2fe' : '#fee2e2' }}; color: {{ $isRazorpayEnabled ? '#0369a1' : '#991b1b' }}; border: 1px solid {{ $isRazorpayEnabled ? '#bae6fd' : '#fecaca' }}; font-size: 0.85rem;">
                GATEWAY: {{ $isRazorpayEnabled ? 'ENABLED' : 'DISABLED' }}
            </span>
        </div>
    </div>
    <div class="separator-breadcrumb border-top mb-4" style="border-color: #e2e8f0 !important;"></div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show shadow-sm" role="alert" style="background-color: #ecfdf5; border: 1px solid #a7f3d0; color: #065f46;">
            <strong><i class="fa fa-check-circle mr-1"></i> Success!</strong> {{ session('success') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close" style="color: #065f46;">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert" style="background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
            <strong><i class="fa fa-exclamation-triangle mr-1"></i> Error!</strong> {{ session('error') }}
            <button type="button" class="close" data-dismiss="alert" aria-label="Close" style="color: #991b1b;">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show shadow-sm" role="alert" style="background-color: #fef2f2; border: 1px solid #fecaca; color: #991b1b;">
            <ul class="mb-0 pl-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="close" data-dismiss="alert" aria-label="Close" style="color: #991b1b;">
                <span aria-hidden="true">&times;</span>
            </button>
        </div>
    @endif

    <form action="{{ route('payment-gateway-settings.razorpay') }}" method="POST" autocomplete="off">
        @csrf

        <!-- Mode Switcher & Master Status Card -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-10 col-md-12">
                <div class="card shadow-sm" style="background-color: #ffffff; border: 1px solid #e2e8f0; border-left: 4px solid #2563eb;">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3" style="border-bottom: 1px solid #f1f5f9;">
                        <h5 class="mb-0 font-weight-bold" style="color: #0f172a;"><i class="fa fa-sliders-h mr-2" style="color: #2563eb;"></i> Gateway Operation Mode & Status</h5>
                        <span class="badge px-3 py-2" style="background-color: #f1f5f9; color: #334155; border: 1px solid #e2e8f0; font-size: 0.8rem;">
                            Active Public Key: <strong style="color: #0f172a;">{{ $activeKeyId ?: 'Not Configured' }}</strong>
                        </span>
                    </div>
                    <div class="card-body py-4">
                        <div class="row">
                            <!-- Switch Mode: Live vs Test -->
                            <div class="col-md-7 mb-3 mb-md-0" style="border-right: 1px solid #f1f5f9;">
                                <label class="font-weight-bold d-block mb-2" style="color: #1e293b;">Switch Environment Mode</label>
                                <div class="btn-group btn-group-toggle d-flex" data-toggle="buttons">
                                    <label class="btn font-weight-bold py-2 flex-fill {{ !$isTestMode ? 'active' : '' }}" style="{{ !$isTestMode ? 'background-color: #10b981; color: #ffffff; border-color: #10b981;' : 'background-color: #ffffff; color: #065f46; border: 1px solid #a7f3d0;' }}">
                                        <input type="radio" name="razorpay_mode" id="mode_live" value="live" {{ !$isTestMode ? 'checked' : '' }}>
                                        <i class="fa fa-check-circle mr-1"></i> Live Mode (Production)
                                    </label>
                                    <label class="btn font-weight-bold py-2 flex-fill {{ $isTestMode ? 'active' : '' }}" style="{{ $isTestMode ? 'background-color: #f59e0b; color: #ffffff; border-color: #f59e0b;' : 'background-color: #ffffff; color: #92400e; border: 1px solid #fcd34d;' }}">
                                        <input type="radio" name="razorpay_mode" id="mode_test" value="test" {{ $isTestMode ? 'checked' : '' }}>
                                        <i class="fa fa-flask mr-1"></i> Test Mode (Sandbox)
                                    </label>
                                </div>
                                <div class="mt-2 small" style="color: #475569;">
                                    Switching to <strong>Test Mode</strong> enables safe testing with simulated cards. Switching to <strong>Live Mode</strong> collects actual student fees.
                                </div>
                            </div>

                            <!-- Enable / Disable Online Payments -->
                            <div class="col-md-5 pl-md-4">
                                <label class="font-weight-bold d-block mb-2" style="color: #1e293b;">Master Gateway Toggle</label>
                                <div class="custom-control custom-switch mt-2">
                                    <input type="hidden" name="is_razorpay_enabled" value="0">
                                    <input type="checkbox" class="custom-control-input" id="is_razorpay_enabled" name="is_razorpay_enabled" value="1" {{ $isRazorpayEnabled ? 'checked' : '' }}>
                                    <label class="custom-control-label font-weight-bold" for="is_razorpay_enabled" style="color: #0f172a; cursor: pointer;">
                                        Enable Online Fee Payments
                                    </label>
                                </div>
                                <div class="small mt-2" style="color: #475569;">
                                    Turn off to temporarily stop public fee payments while preserving all saved credentials.
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Credentials Cards: Live and Test Side by Side -->
        <div class="row justify-content-center mb-4">
            <!-- LIVE MODE CREDENTIALS CARD -->
            <div class="col-lg-5 col-md-6 mb-4">
                <div class="card shadow-sm h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; border-top: 4px solid #10b981;">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3" style="border-bottom: 1px solid #f1f5f9;">
                        <h5 class="mb-0 font-weight-bold" style="color: #065f46;">
                            <i class="fa fa-bolt mr-2 text-success"></i> Live Mode Credentials
                        </h5>
                        @if(!$isTestMode)
                            <span class="badge font-weight-bold px-2 py-1" style="background-color: #dcfce7; color: #166534; border: 1px solid #86efac;">ACTIVE NOW</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <p class="small mb-3" style="color: #475569;">
                            Production credentials provided in your live Razorpay Dashboard. Used when Live Mode is selected.
                        </p>

                        <!-- Live Key ID -->
                        <div class="form-group mb-3">
                            <label for="live_key_id" class="font-weight-bold" style="color: #1e293b;">Live Key ID</label>
                            <input type="text" class="form-control" id="live_key_id" name="live_key_id" value="{{ old('live_key_id', $liveKeyId) }}" placeholder="rzp_live_xxxxxxxxxxxxxx" style="border-color: #cbd5e1; color: #0f172a;">
                        </div>

                        <!-- Live Key Secret -->
                        <div class="form-group mb-3">
                            <label for="live_key_secret" class="font-weight-bold d-flex justify-content-between align-items-center" style="color: #1e293b;">
                                <span>Live Key Secret</span>
                                @if($hasLiveSecret)
                                    <span class="badge" style="background-color: #dcfce7; color: #166534; border: 1px solid #86efac;"><i class="fa fa-lock mr-1"></i> Saved & Encrypted</span>
                                @else
                                    <span class="badge" style="background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0;">Not Configured</span>
                                @endif
                            </label>
                            <input type="password" class="form-control" id="live_key_secret" name="live_key_secret" placeholder="{{ $hasLiveSecret ? '•••••••••••••••• (Leave blank to keep)' : 'Enter Live Key Secret' }}" autocomplete="new-password" style="border-color: #cbd5e1; color: #0f172a;">
                            <small class="form-text" style="color: #64748b;">Encrypted with AES-256-CBC at rest. Leave blank to preserve existing.</small>

                            @if($hasLiveSecret)
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="clear_live_secret" id="clear_live_secret" value="1">
                                    <label class="form-check-label text-danger small font-weight-bold" for="clear_live_secret">
                                        Remove stored live secret
                                    </label>
                                </div>
                            @endif
                        </div>

                        <!-- Live Webhook Secret -->
                        <div class="form-group mb-3">
                            <label for="live_webhook_secret" class="font-weight-bold d-flex justify-content-between align-items-center" style="color: #1e293b;">
                                <span>Live Webhook Secret (Optional)</span>
                                @if($hasLiveWebhookSecret)
                                    <span class="badge" style="background-color: #dcfce7; color: #166534; border: 1px solid #86efac;"><i class="fa fa-lock mr-1"></i> Saved</span>
                                @else
                                    <span class="badge" style="background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0;">Not Configured</span>
                                @endif
                            </label>
                            <input type="password" class="form-control" id="live_webhook_secret" name="live_webhook_secret" placeholder="{{ $hasLiveWebhookSecret ? '•••••••••••••••• (Leave blank to keep)' : 'Enter Live Webhook Secret' }}" autocomplete="new-password" style="border-color: #cbd5e1; color: #0f172a;">

                            @if($hasLiveWebhookSecret)
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="clear_live_webhook_secret" id="clear_live_webhook_secret" value="1">
                                    <label class="form-check-label text-danger small font-weight-bold" for="clear_live_webhook_secret">
                                        Remove live webhook secret
                                    </label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>

            <!-- TEST MODE CREDENTIALS CARD -->
            <div class="col-lg-5 col-md-6 mb-4">
                <div class="card shadow-sm h-100" style="background-color: #ffffff; border: 1px solid #e2e8f0; border-top: 4px solid #f59e0b;">
                    <div class="card-header bg-white d-flex justify-content-between align-items-center py-3" style="border-bottom: 1px solid #f1f5f9;">
                        <h5 class="mb-0 font-weight-bold" style="color: #92400e;">
                            <i class="fa fa-flask mr-2 text-warning"></i> Test Mode Credentials
                        </h5>
                        @if($isTestMode)
                            <span class="badge font-weight-bold px-2 py-1" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d;">ACTIVE NOW</span>
                        @endif
                    </div>
                    <div class="card-body">
                        <p class="small mb-3" style="color: #475569;">
                            Sandbox credentials from Razorpay Test Mode. Used for testing checkout without charging real money.
                        </p>

                        <!-- Test Key ID -->
                        <div class="form-group mb-3">
                            <label for="test_key_id" class="font-weight-bold" style="color: #1e293b;">Test Key ID</label>
                            <input type="text" class="form-control" id="test_key_id" name="test_key_id" value="{{ old('test_key_id', $testKeyId) }}" placeholder="rzp_test_xxxxxxxxxxxxxx" style="border-color: #cbd5e1; color: #0f172a;">
                        </div>

                        <!-- Test Key Secret -->
                        <div class="form-group mb-3">
                            <label for="test_key_secret" class="font-weight-bold d-flex justify-content-between align-items-center" style="color: #1e293b;">
                                <span>Test Key Secret</span>
                                @if($hasTestSecret)
                                    <span class="badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d;"><i class="fa fa-lock mr-1"></i> Saved & Encrypted</span>
                                @else
                                    <span class="badge" style="background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0;">Not Configured</span>
                                @endif
                            </label>
                            <input type="password" class="form-control" id="test_key_secret" name="test_key_secret" placeholder="{{ $hasTestSecret ? '•••••••••••••••• (Leave blank to keep)' : 'Enter Test Key Secret' }}" autocomplete="new-password" style="border-color: #cbd5e1; color: #0f172a;">
                            <small class="form-text" style="color: #64748b;">Encrypted with AES-256-CBC at rest. Leave blank to preserve existing.</small>

                            @if($hasTestSecret)
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="clear_test_secret" id="clear_test_secret" value="1">
                                    <label class="form-check-label text-danger small font-weight-bold" for="clear_test_secret">
                                        Remove stored test secret
                                    </label>
                                </div>
                            @endif
                        </div>

                        <!-- Test Webhook Secret -->
                        <div class="form-group mb-3">
                            <label for="test_webhook_secret" class="font-weight-bold d-flex justify-content-between align-items-center" style="color: #1e293b;">
                                <span>Test Webhook Secret (Optional)</span>
                                @if($hasTestWebhookSecret)
                                    <span class="badge" style="background-color: #fef3c7; color: #92400e; border: 1px solid #fcd34d;"><i class="fa fa-lock mr-1"></i> Saved</span>
                                @else
                                    <span class="badge" style="background-color: #f1f5f9; color: #475569; border: 1px solid #e2e8f0;">Not Configured</span>
                                @endif
                            </label>
                            <input type="password" class="form-control" id="test_webhook_secret" name="test_webhook_secret" placeholder="{{ $hasTestWebhookSecret ? '•••••••••••••••• (Leave blank to keep)' : 'Enter Test Webhook Secret' }}" autocomplete="new-password" style="border-color: #cbd5e1; color: #0f172a;">

                            @if($hasTestWebhookSecret)
                                <div class="form-check mt-2">
                                    <input class="form-check-input" type="checkbox" name="clear_test_webhook_secret" id="clear_test_webhook_secret" value="1">
                                    <label class="form-check-label text-danger small font-weight-bold" for="clear_test_webhook_secret">
                                        Remove test webhook secret
                                    </label>
                                </div>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Webhook Info & Save Button Card -->
        <div class="row justify-content-center mb-4">
            <div class="col-lg-10 col-md-12">
                <div class="card shadow-sm" style="background-color: #ffffff; border: 1px solid #e2e8f0;">
                    <div class="card-body d-flex flex-column flex-md-row justify-content-between align-items-center py-4">
                        <div class="mb-3 mb-md-0 mr-md-4">
                            <strong class="d-block mb-1" style="color: #0f172a; font-size: 0.95rem;">
                                <i class="fa fa-globe mr-1" style="color: #0284c7;"></i> Webhook Endpoint URL:
                            </strong>
                            <div class="p-2 rounded d-inline-block font-weight-bold" style="background-color: #f8fafc; color: #1e40af; border: 1px solid #cbd5e1; font-family: monospace;">
                                {{ $webhookUrl }}
                            </div>
                            <div class="small mt-1" style="color: #475569;">
                                Register this URL in Razorpay Dashboard (under <em>Settings &gt; Webhooks</em>) for events: <code>payment.captured</code>, <code>order.paid</code>.
                            </div>
                        </div>
                        <div>
                            <button type="submit" class="btn btn-primary btn-lg px-4 font-weight-bold shadow-sm" style="background-color: #2563eb; border-color: #2563eb;">
                                <i class="fa fa-save mr-2"></i> Save Razorpay Settings
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </form>

    <!-- Professional Light Security Architecture Card -->
    <div class="row justify-content-center">
        <div class="col-lg-10 col-md-12 mb-4">
            <div class="card shadow-sm" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-left: 4px solid #10b981;">
                <div class="card-body p-4">
                    <h6 class="font-weight-bold mb-3" style="color: #0f172a; font-size: 1rem;">
                        <i class="fa fa-shield-alt text-success mr-2"></i> Gateway Security Architecture
                    </h6>
                    <ul class="mb-0 pl-3" style="color: #334155; line-height: 1.8; font-size: 0.9rem;">
                        <li><strong style="color: #0f172a;">Instant Mode Switch:</strong> Switching between Live and Test modes takes effect immediately across all orders, signature checks, and webhooks without restarting services.</li>
                        <li><strong style="color: #0f172a;">Server-Side Orders:</strong> Payment orders are created by the Laravel backend directly via Razorpay REST API. Frontend checkout never receives private API secrets.</li>
                        <li><strong style="color: #0f172a;">Cryptographic Signature Verification:</strong> All transactions are validated using HMAC-SHA256 signatures server-side and confirmed with the Razorpay API before generating receipts.</li>
                        <li><strong style="color: #0f172a;">Encrypted Credential Storage:</strong> All secret keys are stored in encrypted format (AES-256-CBC) at rest in the database, with automatic fallback to <code>.env</code> / <code>config/services.php</code>.</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>
</div>

@endsection
