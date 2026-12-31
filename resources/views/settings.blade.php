<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>إعدادات الفوترة الإلكترونية — ZATCA Phase 2</title>
  <style>
    * { box-sizing: border-box; }
    body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Tahoma, Arial, sans-serif; background: #f2f7f4; color: #0d211a; margin: 0; padding: 24px; }
    .wrap { max-width: 960px; margin: 0 auto; }
    .header { background: linear-gradient(135deg, #072b1f, #0f6b46); color: #fff; padding: 20px 24px; border-radius: 14px; margin-bottom: 18px; }
    .header h1 { margin: 0 0 4px 0; font-size: 20px; }
    .header p { margin: 0; font-size: 13px; opacity: 0.9; }
    .card { background: #fff; border: 1px solid #c7ddd1; border-radius: 14px; padding: 20px; margin-bottom: 16px; }
    .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 14px; }
    label { display: block; font-size: 12.5px; font-weight: 700; margin-bottom: 4px; }
    input[type="text"], input[type="password"], select, textarea { width: 100%; padding: 9px 12px; border: 1px solid #c7ddd1; border-radius: 10px; font-size: 13.5px; }
    .btn { border: none; border-radius: 999px; padding: 10px 20px; font-weight: 700; cursor: pointer; background: #0f6b46; color: #fff; font-size: 13.5px; }
    .btn-outline { background: #e2f1e9; color: #072b1f; border: 1px solid #0f6b46; }
    .alert-ok { background: #dcfce7; color: #166534; padding: 12px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; }
    .alert-err { background: #fee2e2; color: #991b1b; padding: 12px; border-radius: 10px; margin-bottom: 14px; font-weight: 600; }
    .warn-box { background: #fffbeb; border: 1px solid #fcd34d; border-radius: 10px; padding: 12px; margin: 14px 0; }
    .ltr { direction: ltr; unicode-bidi: embed; font-family: monospace; font-size: 12px; }
  </style>
</head>
<body>
<div class="wrap">
  <div class="header">
    <h1>إعدادات الفوترة الإلكترونية (ZATCA Phase 2)</h1>
    <p>ahmedgamal/laravel-zatca — تخزين مشفّر للمفاتيح وحماية بـ Gate</p>
  </div>

  @if(session('zatca_success'))
    <div class="alert-ok">{{ session('zatca_success') }}</div>
  @endif
  @if(session('zatca_error'))
    <div class="alert-err">{{ session('zatca_error') }}</div>
  @endif
  @if($errors->any())
    <div class="alert-err">{{ $errors->first() }}</div>
  @endif

  <div class="card">
    <div class="grid">
      @foreach(['production' => 'Production CSID', 'simulation' => 'Simulation CSID', 'sandbox' => 'Sandbox CSID'] as $envKey => $title)
        @php $c = $certificates[$envKey] ?? []; @endphp
        <div style="border:1px solid #e2e8f0; border-radius:10px; padding:12px;">
          <strong>{{ $title }}</strong>:
          <span>{{ !empty($c['ready']) ? 'Ready (Encrypted)' : 'Not Configured' }}</span>
          <div class="ltr">CN: {{ $c['cn'] ?? '-' }} | Valid To: {{ $c['valid_to'] ?? '-' }}</div>
        </div>
      @endforeach
    </div>
    <form method="POST" action="{{ route('zatca.ui.preflight') }}" style="margin-top:12px;">
      @csrf
      <input type="hidden" name="environment" value="production" />
      <button type="submit" class="btn btn-outline">فحص التوقيع محلياً بشهادة الإنتاج (آمن)</button>
    </form>
  </div>

  <div class="card">
    <form method="POST" action="{{ route('zatca.ui.settings.update') }}">
      @csrf
      <div class="grid">
        <div>
          <label>البيئة النشطة</label>
          <select name="environment">
            <option value="sandbox" @selected($settings['environment'] === 'sandbox')>Sandbox</option>
            <option value="simulation" @selected($settings['environment'] === 'simulation')>Simulation</option>
            <option value="production" @selected($settings['environment'] === 'production')>Production</option>
          </select>
        </div>
        <div>
          <label>نوع الفاتورة الافتراضي</label>
          <select name="default_invoice_type">
            <option value="0200000" @selected($settings['default_invoice_type'] === '0200000')>Simplified B2C (0200000)</option>
            <option value="0100000" @selected($settings['default_invoice_type'] === '0100000')>Standard B2B (0100000)</option>
          </select>
        </div>
        <div>
          <label>وسيلة الدفع (BR-CL-16)</label>
          <select name="default_payment_means">
            <option value="30" @selected($settings['default_payment_means'] === '30')>30 - Credit Transfer</option>
            <option value="10" @selected($settings['default_payment_means'] === '10')>10 - Cash</option>
            <option value="42" @selected($settings['default_payment_means'] === '42')>42 - Bank Account</option>
            <option value="48" @selected($settings['default_payment_means'] === '48')>48 - Bank Card</option>
          </select>
        </div>
        <div><label>اسم المنشأة</label><input type="text" name="org_name" value="{{ $settings['org_name'] }}" required /></div>
        <div><label>الوحدة التنظيمية</label><input type="text" name="org_unit" value="{{ $settings['org_unit'] }}" required /></div>
        <div><label>الرقم الضريبي (15 رقم)</label><input type="text" name="vat_number" value="{{ $settings['vat_number'] }}" required /></div>
        <div><label>السجل التجاري</label><input type="text" name="cr_number" value="{{ $settings['cr_number'] }}" required /></div>
        <div><label>الشارع</label><input type="text" name="street" value="{{ $settings['street'] }}" required /></div>
        <div><label>رقم المبنى (4 أرقام)</label><input type="text" name="building_no" value="{{ $settings['building_no'] }}" required /></div>
        <div><label>الحي</label><input type="text" name="district" value="{{ $settings['district'] }}" required /></div>
        <div><label>المدينة</label><input type="text" name="city" value="{{ $settings['city'] }}" required /></div>
        <div><label>الرمز البريدي (5 أرقام)</label><input type="text" name="postal_code" value="{{ $settings['postal_code'] }}" required /></div>
        <div><label>الدولة</label><input type="text" name="country_code" value="{{ $settings['country_code'] }}" required /></div>
      </div>

      <div style="margin-top:16px; border-top:1px solid #e2e8f0; padding-top:14px;">
        <strong>الشهادات والمفتاح الخاص (للكتابة فقط — تُحفظ مشفّرة ولا تُعرض أبداً)</strong>
        <div class="grid" style="margin-top:8px;">
          <div>
            <label>Certificate PEM (Write-only)</label>
            <textarea name="certificate_pem" rows="2" placeholder="اتركه فارغاً للإبقاء على الشهادة الحالية المشفّرة"></textarea>
          </div>
          <div>
            <label>Private Key PEM (Write-only)</label>
            <textarea name="private_key_pem" rows="2" placeholder="اتركه فارغاً للإبقاء على المفتاح الخاص المشفّر"></textarea>
          </div>
          <div>
            <label>Binary Security Token (Write-only)</label>
            <input type="password" name="binary_security_token" value="" autocomplete="new-password" placeholder="اتركه فارغاً للإبقاء على القيمة الحالية" />
          </div>
          <div>
            <label>CSID Secret (Write-only)</label>
            <input type="password" name="secret" value="" autocomplete="new-password" placeholder="اتركه فارغاً للإبقاء على القيمة الحالية" />
          </div>
        </div>
      </div>

      <div style="margin-top:14px; background:#ecfdf5; border:1px solid #a7f3d0; border-radius:10px; padding:12px; display:flex; gap:20px; flex-wrap:wrap;">
        <label><input type="checkbox" name="auto_report_pos" value="1" @checked($settings['auto_report_pos'] ?? false) /> الترحيل التلقائي لفواتير نقاط البيع ومرتجعاتها (POS Auto-Report)</label>
        <label><input type="checkbox" name="auto_submit_invoices" value="1" @checked($settings['auto_submit_invoices'] ?? false) /> الترحيل التلقائي لفواتير المبيعات المعتمدة (Auto-Submit Invoices)</label>
      </div>

      <div class="warn-box">
        <div style="display:flex; gap:18px; flex-wrap:wrap; margin-bottom:10px;">
          <label><input type="checkbox" name="enabled" value="1" @checked($settings['enabled']) /> تفعيل ZATCA</label>
          <label><input type="checkbox" name="api_enabled" value="1" @checked($settings['api_enabled']) /> تفعيل HTTP API</label>
          <label><input type="checkbox" name="production_enabled" value="1" @checked($settings['production_enabled']) /> تفعيل بوابة الإنتاج الفعلية</label>
        </div>
        <label>تأكيد صريح لتفعيل الإنتاج (اكتب <span class="ltr">ENABLE PRODUCTION</span> عند التبديل للإنتاج)</label>
        <input type="text" name="production_confirmation" value="" placeholder="ENABLE PRODUCTION" class="ltr" />
      </div>

      <button type="submit" class="btn">حفظ إعدادات ZATCA</button>
    </form>
  </div>
</div>
</body>
</html>
