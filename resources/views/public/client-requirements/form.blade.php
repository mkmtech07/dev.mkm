@php
    $companyName = $websiteSettings->site_name ?: config('app.name', 'CMS Website');
    $requiredPages = old('required_pages', $requirement->required_pages ?: []);
    $specialFeatures = old('special_features', $requirement->special_features ?: []);
    $preferredColors = old('preferred_colors', $requirement->preferred_colors ?: ['', '', '']);
    $referenceWebsites = old('reference_websites', $requirement->reference_websites ?: ['', '']);
    $socialLinks = old('social_links', $requirement->social_links ?: []);
    $locked = $requirement->isPublicLocked();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Project Requirement Form | {{ $companyName }}</title>
    @if($websiteSettings->favicon)<link rel="icon" href="{{ asset($websiteSettings->favicon) }}">@endif
    <style>
        * { box-sizing: border-box; }
        body { background: #f3f6fb; color: #172033; font-family: Inter, system-ui, -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif; line-height: 1.5; margin: 0; }
        a { color: #2563eb; }
        .page { margin: 0 auto; max-width: 1120px; padding: 28px 18px 56px; }
        .top { align-items: center; display: flex; gap: 14px; justify-content: space-between; margin-bottom: 22px; }
        .brand { align-items: center; display: flex; gap: 12px; min-width: 0; }
        .brand img { max-height: 52px; max-width: 140px; object-fit: contain; }
        .brand-mark { background: #0f766e; border-radius: 8px; color: #fff; display: grid; font-weight: 800; height: 44px; place-items: center; width: 44px; }
        .brand-title { font-size: 18px; font-weight: 800; line-height: 1.1; }
        .brand-subtitle, .muted { color: #667085; }
        .panel { background: #fff; border: 1px solid #dfe7f2; border-radius: 8px; box-shadow: 0 14px 34px rgba(15, 23, 42, 0.06); margin-bottom: 18px; }
        .panel-head { border-bottom: 1px solid #e7edf5; padding: 18px 20px; }
        .panel-head h2 { font-size: 18px; margin: 0 0 4px; }
        .panel-body { padding: 20px; }
        .intro { display: grid; gap: 16px; grid-template-columns: 1.6fr 1fr; margin-bottom: 20px; }
        .summary { background: #172033; border-radius: 8px; color: #fff; padding: 20px; }
        .summary .muted { color: #cbd5e1; }
        .grid { display: grid; gap: 16px; grid-template-columns: repeat(2, minmax(0, 1fr)); }
        .grid-3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .field { margin-bottom: 16px; }
        label { display: inline-block; font-weight: 650; margin-bottom: 6px; }
        input, select, textarea { background: #fff; border: 1px solid #cfd8e6; border-radius: 7px; color: #172033; font: inherit; min-height: 42px; padding: 9px 11px; width: 100%; }
        textarea { min-height: 96px; resize: vertical; }
        input:focus, select:focus, textarea:focus { border-color: #2563eb; box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.14); outline: 0; }
        .checks { display: grid; gap: 10px; grid-template-columns: repeat(3, minmax(0, 1fr)); }
        .check { align-items: center; background: #f8fafc; border: 1px solid #dfe7f2; border-radius: 7px; display: flex; gap: 8px; padding: 10px; }
        .check input { min-height: auto; width: auto; }
        .check label { font-weight: 500; margin: 0; }
        .help { color: #667085; font-size: 13px; margin-top: 6px; }
        .error { color: #b42318; font-size: 13px; margin-top: 5px; }
        .alert { border-radius: 8px; margin-bottom: 18px; padding: 14px 16px; }
        .alert-danger { background: #fef3f2; border: 1px solid #fecdca; color: #912018; }
        .alert-success { background: #ecfdf3; border: 1px solid #abefc6; color: #067647; }
        .alert-info { background: #eff6ff; border: 1px solid #bfdbfe; color: #1e3a8a; }
        .actions { align-items: center; display: flex; gap: 12px; justify-content: flex-end; }
        .btn { background: #2563eb; border: 1px solid #2563eb; border-radius: 7px; color: #fff; cursor: pointer; font-weight: 700; padding: 11px 18px; }
        .btn:disabled { cursor: not-allowed; opacity: 0.65; }
        .required { color: #dc2626; }
        @media (max-width: 800px) {
            .intro, .grid, .grid-3, .checks { grid-template-columns: 1fr; }
            .top { align-items: flex-start; flex-direction: column; }
            .panel-body, .panel-head { padding: 16px; }
        }
    </style>
</head>
<body>
    <main class="page">
        <header class="top">
            <div class="brand">
                @if($websiteSettings->logo)
                    <img src="{{ asset($websiteSettings->logo) }}" alt="{{ $companyName }} logo">
                @else
                    <div class="brand-mark">{{ str($companyName)->substr(0, 1)->upper() }}</div>
                @endif
                <div>
                    <div class="brand-title">{{ $companyName }}</div>
                    @if($websiteSettings->site_tagline)<div class="brand-subtitle">{{ $websiteSettings->site_tagline }}</div>@endif
                </div>
            </div>
        </header>

        <section class="intro">
            <div class="panel">
                <div class="panel-body">
                    <h1 style="font-size: 28px; line-height: 1.15; margin: 0 0 10px;">Project Requirement Form</h1>
                    <p class="muted" style="margin: 0;">Please fill this form so we can understand your business and prepare your website/CMS project properly.</p>
                </div>
            </div>
            <div class="summary">
                <div class="muted">Prepared for</div>
                <div style="font-size: 20px; font-weight: 800;">{{ $requirement->client_name }}</div>
                @if($requirement->client_business_name)<div>{{ $requirement->client_business_name }}</div>@endif
                @if($requirement->package_name || $requirement->servicePackage)
                    <div class="muted" style="margin-top: 12px;">Package</div>
                    <div>{{ $requirement->package_name ?: $requirement->servicePackage?->name }}</div>
                @endif
            </div>
        </section>

        @if($submitted)
            <div class="alert alert-success">Thank you. Your project requirements have been submitted successfully. We will review the details and contact you soon.</div>
        @endif

        @if($locked)
            <div class="alert alert-info">This requirement form is closed. Please contact us if you need to change any submitted details.</div>
        @elseif(!$submitted)
            @if($errors->any())
                <div class="alert alert-danger">
                    <strong>Please correct the highlighted fields.</strong>
                    <ul style="margin: 8px 0 0;">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
                </div>
            @endif

            <form method="POST" action="{{ route('client-requirements.public.submit', $requirement->public_token) }}" enctype="multipart/form-data">
                @csrf

                <section class="panel">
                    <div class="panel-head"><h2>Basic Business Details</h2><div class="muted">Business identity and contact information.</div></div>
                    <div class="panel-body">
                        <div class="grid">
                            <div class="field"><label for="business_name">Business name <span class="required">*</span></label><input id="business_name" name="business_name" value="{{ old('business_name', $requirement->business_name ?: $requirement->client_business_name) }}" required maxlength="255">@error('business_name')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="business_phone">Business phone</label><input id="business_phone" name="business_phone" value="{{ old('business_phone', $requirement->business_phone ?: $requirement->client_phone) }}" maxlength="30">@error('business_phone')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="business_whatsapp">WhatsApp</label><input id="business_whatsapp" name="business_whatsapp" value="{{ old('business_whatsapp', $requirement->business_whatsapp) }}" maxlength="30">@error('business_whatsapp')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="business_email">Business email</label><input id="business_email" name="business_email" type="email" value="{{ old('business_email', $requirement->business_email ?: $requirement->client_email) }}" maxlength="255">@error('business_email')<div class="error">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="field"><label for="business_description">Business description</label><textarea id="business_description" name="business_description">{{ old('business_description', $requirement->business_description) }}</textarea>@error('business_description')<div class="error">{{ $message }}</div>@enderror</div>
                        <div class="field"><label for="business_address">Business address</label><textarea id="business_address" name="business_address">{{ old('business_address', $requirement->business_address) }}</textarea>@error('business_address')<div class="error">{{ $message }}</div>@enderror</div>
                        <div class="grid">
                            <div class="field"><label for="existing_website_url">Existing website URL</label><input id="existing_website_url" name="existing_website_url" type="url" value="{{ old('existing_website_url', $requirement->existing_website_url) }}" placeholder="https://example.com">@error('existing_website_url')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="google_map_link">Google map link</label><input id="google_map_link" name="google_map_link" value="{{ old('google_map_link', $requirement->google_map_link) }}">@error('google_map_link')<div class="error">{{ $message }}</div>@enderror</div>
                        </div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Branding</h2><div class="muted">Logo, design direction, colors, and references.</div></div>
                    <div class="panel-body">
                        <div class="grid">
                            <div class="field"><label for="logo">Logo upload</label><input id="logo" name="logo" type="file" accept=".jpg,.jpeg,.png,.webp,.pdf"><div class="help">Allowed: JPG, PNG, WEBP, PDF. Max 10 MB.</div>@error('logo')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="design_style">Design style</label><select id="design_style" name="design_style"><option value="">Select style</option>@foreach(['Modern','Corporate','Minimal','Creative','Premium','Simple'] as $style)<option value="{{ $style }}" @selected(old('design_style', $requirement->design_style) === $style)>{{ $style }}</option>@endforeach</select>@error('design_style')<div class="error">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="grid grid-3">
                            @for($i = 0; $i < 3; $i++)
                                <div class="field"><label for="preferred_color_{{ $i }}">Preferred color {{ $i + 1 }}</label><input id="preferred_color_{{ $i }}" name="preferred_colors[]" value="{{ $preferredColors[$i] ?? '' }}" placeholder="#0f766e or Blue"></div>
                            @endfor
                        </div>
                        <div class="field"><label for="logo_notes">Branding notes</label><textarea id="logo_notes" name="logo_notes">{{ old('logo_notes', $requirement->logo_notes) }}</textarea>@error('logo_notes')<div class="error">{{ $message }}</div>@enderror</div>
                        <div class="grid">
                            @for($i = 0; $i < 2; $i++)
                                <div class="field"><label for="reference_website_{{ $i }}">Reference website {{ $i + 1 }}</label><input id="reference_website_{{ $i }}" name="reference_websites[]" value="{{ $referenceWebsites[$i] ?? '' }}" placeholder="https://example.com"></div>
                            @endfor
                        </div>
                        <div class="field"><label for="reference_websites_text">More reference websites</label><textarea id="reference_websites_text" name="reference_websites_text" placeholder="One website per line">{{ old('reference_websites_text') }}</textarea></div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Required Website Pages</h2><div class="muted">Select common pages and add custom pages if needed.</div></div>
                    <div class="panel-body">
                        <div class="checks">
                            @foreach(['Home','About','Services','Products','Gallery','Testimonials','FAQ','Blog','Contact','Privacy Policy','Terms & Conditions'] as $page)
                                <div class="check"><input id="page_{{ $loop->index }}" name="required_pages[]" type="checkbox" value="{{ $page }}" @checked(in_array($page, $requiredPages, true))><label for="page_{{ $loop->index }}">{{ $page }}</label></div>
                            @endforeach
                        </div>
                        <div class="field" style="margin-top: 16px;"><label for="custom_pages">Custom pages</label><textarea id="custom_pages" name="custom_pages" placeholder="One custom page per line">{{ old('custom_pages') }}</textarea></div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Services / Products</h2><div class="muted">List what you sell, offer, or want to show on the site.</div></div>
                    <div class="panel-body">
                        <div class="grid">
                            <div class="field"><label for="services_list_text">Services list</label><textarea id="services_list_text" name="services_list_text" placeholder="One service per line">{{ old('services_list_text', implode("\n", $requirement->services_list ?: [])) }}</textarea>@error('services_list')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="product_categories_text">Product categories</label><textarea id="product_categories_text" name="product_categories_text" placeholder="One category per line">{{ old('product_categories_text', implode("\n", $requirement->product_categories ?: [])) }}</textarea>@error('product_categories')<div class="error">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="field"><label for="content_notes">Short descriptions, price info, and content notes</label><textarea id="content_notes" name="content_notes">{{ old('content_notes', $requirement->content_notes) }}</textarea>@error('content_notes')<div class="error">{{ $message }}</div>@enderror</div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Content and Media</h2><div class="muted">Upload images, brochures, documents, product files, or other project assets.</div></div>
                    <div class="panel-body">
                        <div class="field"><label for="files">Uploaded files</label><input id="files" name="files[]" type="file" multiple accept=".jpg,.jpeg,.png,.webp,.pdf,.doc,.docx,.xls,.xlsx,.zip"><div class="help">Allowed: JPG, PNG, WEBP, PDF, DOC, DOCX, XLS, XLSX, ZIP. Max 10 MB each and 50 MB total.</div>@error('files')<div class="error">{{ $message }}</div>@enderror @error('files.*')<div class="error">{{ $message }}</div>@enderror</div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Social Links</h2><div class="muted">Add the public links you want displayed.</div></div>
                    <div class="panel-body grid grid-3">
                        @foreach(['facebook' => 'Facebook', 'instagram' => 'Instagram', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'whatsapp' => 'WhatsApp', 'other' => 'Other links'] as $key => $label)
                            <div class="field"><label for="social_{{ $key }}">{{ $label }}</label><input id="social_{{ $key }}" name="social_links[{{ $key }}]" value="{{ $socialLinks[$key] ?? '' }}"></div>
                        @endforeach
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Domain / Hosting</h2><div class="muted">Tell us what is ready and where help is needed.</div></div>
                    <div class="panel-body">
                        <div class="grid">
                            <div class="field"><label for="domain_status">Already have domain?</label><select id="domain_status" name="domain_status"><option value="">Select</option>@foreach(['yes' => 'Yes', 'no' => 'No', 'need_help' => 'Need help'] as $value => $label)<option value="{{ $value }}" @selected(old('domain_status', $requirement->domain_status) === $value)>{{ $label }}</option>@endforeach</select></div>
                            <div class="field"><label for="domain_name">Domain name</label><input id="domain_name" name="domain_name" value="{{ old('domain_name', $requirement->domain_name) }}" placeholder="example.com"></div>
                            <div class="field"><label for="hosting_status">Already have hosting?</label><select id="hosting_status" name="hosting_status"><option value="">Select</option>@foreach(['yes' => 'Yes', 'no' => 'No', 'need_help' => 'Need help'] as $value => $label)<option value="{{ $value }}" @selected(old('hosting_status', $requirement->hosting_status) === $value)>{{ $label }}</option>@endforeach</select></div>
                            <div class="field"><label for="hosting_provider">Hosting provider</label><input id="hosting_provider" name="hosting_provider" value="{{ old('hosting_provider', $requirement->hosting_provider) }}"></div>
                        </div>
                        <div class="field"><label for="admin_access_notes">Domain, hosting, or admin access notes</label><textarea id="admin_access_notes" name="admin_access_notes">{{ old('admin_access_notes', $requirement->admin_access_notes) }}</textarea>@error('admin_access_notes')<div class="error">{{ $message }}</div>@enderror</div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Special Features</h2><div class="muted">Select features that may be needed now or later.</div></div>
                    <div class="panel-body">
                        <div class="checks">
                            @foreach(['Contact form','WhatsApp button','Google map','Gallery','Blog','Newsletter','Admin panel','SEO setup','Payment gateway later','Ecommerce later','Billing system later'] as $feature)
                                <div class="check"><input id="feature_{{ $loop->index }}" name="special_features[]" type="checkbox" value="{{ $feature }}" @checked(in_array($feature, $specialFeatures, true))><label for="feature_{{ $loop->index }}">{{ $feature }}</label></div>
                            @endforeach
                        </div>
                        <div class="field" style="margin-top: 16px;"><label for="special_features_other">Other feature notes</label><textarea id="special_features_other" name="special_features_other">{{ old('special_features_other') }}</textarea></div>
                    </div>
                </section>

                <section class="panel">
                    <div class="panel-head"><h2>Final Notes</h2><div class="muted">Anything else we should know before starting?</div></div>
                    <div class="panel-body">
                        <div class="grid">
                            <div class="field"><label for="additional_notes">Additional requirements</label><textarea id="additional_notes" name="additional_notes">{{ old('additional_notes', $requirement->additional_notes) }}</textarea>@error('additional_notes')<div class="error">{{ $message }}</div>@enderror</div>
                            <div class="field"><label for="expected_timeline">Deadline</label><input id="expected_timeline" name="expected_timeline" value="{{ old('expected_timeline', $requirement->expected_timeline) }}" maxlength="100">@error('expected_timeline')<div class="error">{{ $message }}</div>@enderror</div>
                        </div>
                        <div class="check">
                            <input id="confirmation" name="confirmation" type="checkbox" value="1" @checked(old('confirmation')) required>
                            <label for="confirmation">I confirm the submitted information is correct to the best of my knowledge. <span class="required">*</span></label>
                        </div>
                        @error('confirmation')<div class="error">{{ $message }}</div>@enderror
                    </div>
                </section>

                <div class="actions">
                    <button class="btn" type="submit">Submit Requirements</button>
                </div>
            </form>
        @endif
    </main>
</body>
</html>
