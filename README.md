# Laravel ZATCA

العربية | [English](README.en.md)

حزمة Laravel للمرحلة الثانية من الفوترة الإلكترونية في السعودية (هيئة الزكاة والضريبة والجمارك، فاتورة): تبني ملف XML بصيغة UBL 2.1، وتحسب هاش الفاتورة، وتوقّعه بشهادة وحدة توليد الفاتورة (EGS)، وتولّد رمز QR بصيغة TLV/Base64، وتتعامل مع واجهات فاتورة للتسجيل (CSR، شهادة الالتزام CSID، شهادة الإنتاج CSID)، وفحوصات الالتزام، والمقاصة (Clearance)، والإبلاغ (Reporting).

الحزمة بلا حالة: تأخذ قيماً صريحة وتعيد قيماً. لا تحتوي على Models أو Migrations أو Routes أو Jobs أو Queues أو تخزين لبيانات الاعتماد، ولا تضيف أي أمر artisan.

- Packagist: https://packagist.org/packages/ahmedgamal/laravel-zatca
- GitHub: https://github.com/ahmed-gamal-dev/laravel-zatca
- الرخصة: MIT

## ما تغطيه الحزمة

| المجال | الحالة |
| --- | --- |
| رمز QR للمرحلة الأولى (5 حقول TLV بدون توقيع) | نعم، `Qr\QrCode::phase1()` |
| رمز QR للمرحلة الثانية (حتى 9 حقول) | نعم، مضمّن داخل XML الموقّع |
| بناء XML بصيغة UBL 2.1 | فاتورة ضريبية (`0100000`) وفاتورة مبسطة (`0200000`) وإشعار دائن (`381`) وإشعار مدين (`383`) |
| بيانات السداد (BR-49) | تُخرج دائماً، والافتراضي `30` ويمكن تغييرها لكل فاتورة |
| وحدة القياس لكل بند | نعم، `unit_code` والافتراضي `PCE` |
| هاش الفاتورة (تحويل BR-KSA-26) | نعم |
| توقيع XAdES بمفتاح EC من نوع secp256k1 | نعم، داخل `ext:UBLExtensions` |
| توليد CSR بمفتاح جديد أو بإعادة استخدام المفتاح | نعم، بقالب مختلف لكل بيئة |
| شهادة الالتزام وشهادة الإنتاج | نعم |
| فحص فاتورة الالتزام | نعم |
| المقاصة (للفواتير الضريبية) | نعم |
| الإبلاغ (للفواتير المبسطة) | نعم |
| قراءة الردود مع الحفاظ على أكواد ZATCA | نعم |

## ما لا تغطيه الحزمة

هذا القسم مهم قبل التخطيط للتكامل. ما يلي حقائق في الكود وليست تحفظات:

- **ما يمكن أن يعبر عنه الإشعار.** الإشعار يُبنى من القيم نفسها التي تُبنى منها الفاتورة، بمبالغ موجبة و`invoice.billing_reference` يسمّي المستند المصحَّح، وهذه هي الطريقة التي تتوقعها ZATCA. الإشعارات الجزئية، وتصحيح أكثر من فاتورة في إشعار واحد، ومراجع الدفعات المقدمة غير مدعومة.
- **فئتا الضريبة `Z` و`E`.** المدعوم فقط `S` (النسبة الأساسية) و`O` (خارج النطاق مع `VATEX-SA-OOS` وسبب من المكلف).
- **عملة غير الريال.** لا تحويل عملات ولا فواتير بعملة أجنبية.
- **أنواع الفواتير** غير `0100000` و`0200000`: لا علم تصدير، ولا فاتورة طرف ثالث أو توريد اسمي أو ملخصة، ولا فاتورة مُصدرة ذاتياً، ولا مراجع دفعات مقدمة.
- **الخصومات على مستوى المستند.** الخصم على مستوى البند فقط، ويُجمع في `discount_amount`.
- **رسم صورة QR أو PDF أو تصميم الفاتورة.** الحزمة تعيد حمولة QR بصيغة Base64.
- **التخزين وسلامة السلسلة.** لا Models ولا Migrations ولا تخصيص للعدّاد التسلسلي (ICV) ولا أقفال. التطبيق المضيف هو المسؤول عن تخصيص العدّاد وهاش الفاتورة السابقة بشكل ذري، وعن تخزين بايتات XML الموقّع كما هي.
- **تخزين بيانات الاعتماد وتشفيرها وتدويرها وأتمتة OTP.**
- **إعادة المحاولة والطوابير والتسويات.** انتهاء المهلة يعني نتيجة إرسال غير محسومة، والتطبيق المضيف هو من يحسمها.
- **Schematron وSDK الخاصان بـ ZATCA.** خط التكامل يتحقق من المستندات الموقعة على مخطط UBL 2.1 الرسمي ويفحص القواعد التي يمكن فحصها محلياً، لكن Schematron وSDK الخاصين بـ ZATCA لا يعملان هنا، ولم يُرسل شيء إلى بيئة ZATCA حقيقية. تبقى Sandbox أول اختبار فعلي.

## المتطلبات

- PHP `^8.2`
- Laravel 12 أو 13 (`illuminate/http` و`illuminate/support` بإصدار `^12.0|^13.0`)
- الإضافات: `bcmath` و`dom` و`libxml` و`json` و`mbstring` و`openssl` (مع دعم secp256k1)

### Laravel 13

قيود `main` تقبل `^12.0|^13.0`. الإصدار المنشور (`v1.0.1`) ما زال يطلب `^12.0`، وعلى تطبيق Laravel 13 يرفض Composer تثبيته لأن `laravel/framework` يستبدل هذين المكوّنين بإصداره. إن كنت تثبّت قبل الإصدار التالي، فثبّت من المستودع مباشرة:

```bash
git clone https://github.com/ahmed-gamal-dev/laravel-zatca.git packages/laravel-zatca
composer config repositories.zatca path packages/laravel-zatca
composer require ahmedgamal/laravel-zatca:@dev
```

## التثبيت

```bash
composer require ahmedgamal/laravel-zatca
php artisan vendor:publish --tag=zatca-config
```

هذا هو أمر artisan الوحيد في الحزمة. لا توجد Migrations تُنشر ولا وسوم أخرى.

الإصدار `v1.0.1` على Packagist يشير إلى آخر Commit في `main`، لذلك `composer require` يثبّت الكود الحالي في المستودع. لا تحتاج إلى إضافة VCS repository إلا إذا كنت على Laravel 13 كما في الأعلى.

Laravel يكتشف `Ahmedgamal\Zatca\ZatcaServiceProvider` تلقائياً. الحاوية تربط `ZatcaConfig` و`Api\ZatcaClient`. أما أصناف XML وQR وCSR والتوقيع فهي كائنات عادية تنشئها بنفسك.

## الإعداد

كل القيم تأتي من `config/zatca.php`، وهو الملف الوحيد الذي يقرأ متغيرات البيئة، لذلك يعمل تخزين الإعدادات مؤقتاً (config cache) بشكل طبيعي.

| مفتاح الإعداد | متغير البيئة | الافتراضي | الغرض |
| --- | --- | --- | --- |
| `api_enabled` | `ZATCA_API_ENABLED` | `false` | المفتاح الرئيسي لنداءات HTTP. يجب أن تكون القيمة `true` حرفياً، والفحص صارم فالقيمة `1` لا تعمل. العمليات المحلية (XML، QR، CSR، التوقيع) لا تحتاجه. |
| `production_enabled` | `ZATCA_PRODUCTION_ENABLED` | `false` | مفتاح ثانٍ، مطلوب فقط عندما تكون `environment` هي `production`. |
| `environment` | `ZATCA_ENV` | `sandbox` | `sandbox` أو `simulation` أو `production`. أي قيمة أخرى ترمي استثناءً. |
| `http_timeout` | `ZATCA_HTTP_TIMEOUT` | `30` | مهلة الرد بالثواني، من 1 إلى 300. |
| `connect_timeout` | `ZATCA_CONNECT_TIMEOUT` | `10` | مهلة الاتصال بالثواني، من 1 إلى 300. |
| `environments.sandbox.base_url` | `ZATCA_SANDBOX_BASE_URL` | فارغ | جذر الواجهة مع بادئة البيئة. |
| `environments.simulation.base_url` | `ZATCA_SIMULATION_BASE_URL` | فارغ | نفسه لبيئة simulation. |
| `environments.production.base_url` | `ZATCA_PRODUCTION_BASE_URL` | فارغ | نفسه لبيئة الإنتاج. |
| `paths.compliance_csid` | `ZATCA_COMPLIANCE_CSID_PATH` | `/compliance` | إصدار شهادة الالتزام. |
| `paths.compliance_invoices` | `ZATCA_COMPLIANCE_INVOICES_PATH` | `/compliance/invoices` | فحص فاتورة الالتزام. |
| `paths.production_csid` | `ZATCA_PRODUCTION_CSID_PATH` | `/production/csids` | تحويل شهادة الالتزام إلى شهادة إنتاج. |
| `paths.reporting` | `ZATCA_REPORTING_PATH` | `/invoices/reporting/single` | الإبلاغ عن الفاتورة المبسطة. |
| `paths.clearance` | `ZATCA_CLEARANCE_PATH` | `/invoices/clearance/single` | مقاصة الفاتورة الضريبية. |

مثال `.env` لاختبار في Sandbox:

```dotenv
ZATCA_API_ENABLED=true
ZATCA_ENV=sandbox
ZATCA_SANDBOX_BASE_URL=https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal
```

الروابط الفارغة، والبيئة غير المعروفة، وبيانات الاعتماد داخل الرابط، والرابط غير HTTPS، والمسار النسبي غير المبدوء بـ `/`، كلها ترمي `InvalidArgumentException` قبل أي طلب. لا توجد إعادة محاولة تلقائية ولا تتبع تحويلات، فـ `allow_redirects` معطّلة حتى لا تتبع بيانات الاعتماد أي تحويل.

## البيئات

| البيئة | جذر الواجهة | الوصف |
| --- | --- | --- |
| Sandbox | `https://gw-fatoora.zatca.gov.sa/e-invoicing/developer-portal` | بيئة اختبار مفتوحة. أي رقم ضريبي مطابق للصيغة يعمل. فحوصات الالتزام غير مطلوبة، فيمكن طلب شهادة الإنتاج مباشرة بعد شهادة الالتزام. |
| Simulation | `https://gw-fatoora.zatca.gov.sa/e-invoicing/simulation` | بيانات مكلف حقيقية، وبيئة ما قبل الإنتاج عند ZATCA. فحوصات الالتزام مطلوبة قبل شهادة الإنتاج. |
| Production | `https://gw-fatoora.zatca.gov.sa/e-invoicing/core` | الفواتير الحقيقية. المقاصة والإبلاغ هنا ملزمان نظاماً. |

جذر الواجهة يجب أن يتضمن بادئة البيئة، لأن الحزمة تضيف المسار النسبي فقط. استخدام `https://gw-fatoora.zatca.gov.sa` وحده يعطي 404.

بيانات الاعتماد لكل بيئة على حدة. شهادة Sandbox لا تعمل في simulation، وشهادة الالتزام لا تعمل على المقاصة أو الإبلاغ.

## التسجيل (Onboarding)

المسار واحد في كل بيئة مع قالب وفحوصات مختلفة.

**1. طلب توقيع الشهادة (CSR).** القالب يعتمد على البيئة: Sandbox يستخدم `TSTZATCA-Code-Signing`، وsimulation يستخدم `PREZATCA-Code-Signing`، والإنتاج يستخدم `ZATCA-Code-Signing`. و`CsrGenerator` يختار القالب من وسيط البيئة، فمرّر البيئة التي تسجّل فيها.

```php
use Ahmedgamal\Zatca\Data\CsrData;
use Ahmedgamal\Zatca\Onboarding\CsrGenerator;

$csrData = new CsrData(
    vatNumber: '311111111111113',        // 15 رقماً، تبدأ وتنتهي بـ 3
    solutionName: 'MyApp',
    version: '1.0.0',
    serialNumber: 'POS-0001',            // رقم الجهاز، فريد لكل وحدة
    commonName: 'POS-0001',
    organizationName: 'شركة المثال',
    organizationalUnitName: 'BR-0001',   // الفرع؛ يجب أن يكون 10 أرقام إذا كان الرقم الحادي عشر من الرقم الضريبي 1
    countryCode: 'SA',
    registeredAddress: 'الرياض',
    businessCategory: 'تجزئة',
    standard: true,                      // أنواع الفواتير التي سترسلها الوحدة
    simplified: true,
);

$csr = (new CsrGenerator())->generate($csrData, 'sandbox');
$csr->csrPem;         // هذا ما يُرسل
$csr->privateKeyPem;  // هذا يُخزَّن، ولا يمكن استرجاعه لاحقاً
```

الوسيطان `standard` و`simplified` يحددان نوع الفاتورة في CSR (`1100` عند تفعيل الاثنين، و`0100` عند تفعيل المبسطة فقط)، ويحددان أيضاً المستندات التي ستطلبها فحوصات الالتزام.

لإعادة توليد CSR بالمفتاح نفسه، مرّره مرة أخرى: `generate($csrData, 'sandbox', $csr->privateKeyPem)`. شهادة الإنتاج يجب أن تُستخدم بالمفتاح نفسه الذي وُلّد مع CSR، فاحتفظ به.

**2. الرمز لمرة واحدة (OTP).** استخرجه من بوابة فاتورة للوحدة ثم استخدمه فوراً. الحزمة لا تطلب OTP ولا تخزّنه.

**3. شهادة الالتزام.**

```php
$compliance = $client->complianceCsid($csr->csrPem, $otp);
if (! $compliance->success) {
    // $compliance->reason: invalid_otp أو invalid_csr أو missing_compliance_steps أو request_failed أو invalid_response
}
$complianceCredentials = $compliance->credentials();  // binarySecurityToken + secret
$complianceCertificate = $compliance->certificatePem();
$complianceRequestId   = $compliance->requestId();
```

**4. فحوصات الالتزام (simulation والإنتاج).** وقّع المستندات التي أعلنها CSR وأرسلها. Sandbox يقبل طلب شهادة الإنتاج بدون هذه الخطوة، أما simulation والإنتاج فلا، ويعيدان `missing_compliance_steps` حتى تنجح الفحوصات.

```php
$signed = (new InvoiceSigner())->sign($xml, $complianceCertificate, $csr->privateKeyPem);
$check  = $client->complianceInvoice($signed->toRequest(), $complianceCredentials);
```

**5. شهادة الإنتاج.**

```php
$production = $client->productionCsid($complianceRequestId, $complianceCredentials);
$productionCredentials = $production->credentials();
$productionCertificate = $production->certificatePem();
```

**6. المقاصة والإبلاغ** ببيانات اعتماد الإنتاج. شهادة الإنتاج توقّع، ورمز الإنتاج يصادق، وهما كائنان مختلفان وكلاهما مطلوب.

## بناء الفاتورة

`InvoiceData` يأخذ مصفوفة واحدة فيها ستة أقسام: `seller` و`buyer` و`invoice` و`chain` و`totals` و`lines`.

- المبالغ والكميات والنسب نصوص عشرية بمنزلتين كحد أقصى و12 رقماً صحيحاً كحد أقصى. القيم السالبة مرفوضة.
- `totals.subtotal` هو مجموع صافي البنود مضافاً إليه خصومات البنود. و`totals.discount_amount` هو مجموع خصومات البنود. ويجب أن تتطابق الإجماليات مع البنود ومجموعات الضريبة حتى القرش.
- `invoice.issue_date` بصيغة `Y-m-d` و`invoice.issue_time` بصيغة `H:i:sZ`، وكلاهما بتوقيت UTC.
- `chain.icv` عدّاد صحيح، و`chain.previous_hash` هاش الفاتورة السابقة أو `InvoiceChain::FIRST_PREVIOUS_HASH` للفاتورة الأولى.

### فاتورة ضريبية (B2B)

```php
use Ahmedgamal\Zatca\Data\InvoiceData;
use Ahmedgamal\Zatca\Xml\InvoiceBuilder;
use Ahmedgamal\Zatca\Xml\InvoiceChain;
use Ahmedgamal\Zatca\Xml\InvoiceUuid;

$values = [
    'seller' => [
        'name' => 'شركة المثال للتجارة',
        'vat_number' => '311111111111113',
        'registration_number' => '1010123456',   // السجل التجاري، مطلوب عند ZATCA
        'street_name' => 'طريق الملك فهد',
        'building_number' => '1234',             // 4 أرقام
        'additional_number' => '5678',           // 4 أرقام
        'district' => 'العليا',
        'city' => 'الرياض',
        'postal_code' => '12211',                // 5 أرقام
        'country_code' => 'SA',
    ],
    'buyer' => [
        'name' => 'شركة المشتري',
        'vat_number' => '300000000000003',       // مطلوب في الفاتورة الضريبية
        'street_name' => 'طريق الأمير سلطان',
        'building_number' => '4321',
        'additional_number' => '8765',
        'district' => 'الروضة',
        'city' => 'جدة',
        'postal_code' => '23434',
        'country_code' => 'SA',
    ],
    'invoice' => [
        'number' => 'INV-2026-0001',
        'uuid' => InvoiceUuid::generate(),       // إصدار v4، يُولَّد مرة ويُخزَّن
        'issue_date' => '2026-12-29',
        'issue_time' => '18:30:00Z',
        'supply_date' => '2026-12-29',           // مطلوب في الفاتورة الضريبية
        'type_code' => '388',
        'type_name' => '0100000',
        'currency_code' => 'SAR',
    ],
    'chain' => InvoiceChain::first()->toArray(),
    'totals' => [
        'subtotal' => '1000.00',
        'discount_amount' => '0.00',
        'tax_amount' => '150.00',
        'total_amount' => '1150.00',
    ],
    'lines' => [[
        'name' => 'خدمة استشارية',
        'quantity' => '1.00',
        'unit_price' => '1000.00',
        'discount_amount' => '0.00',
        'tax_percentage' => '15.00',
        'tax_amount' => '150.00',
        'line_total' => '1000.00',
        'tax_category' => 'S',
    ]],
];

$xml = (new InvoiceBuilder())->build(InvoiceData::fromArray($values));
```

`InvoiceBuilder::build()` يشغّل المدقق المحلي أولاً ويرمي استثناءً عند وجود تعارض في المدخلات.

### بيانات السداد ووحدة القياس

كل مستند يحمل `cac:PaymentMeans/cbc:PaymentMeansCode`. الافتراضي `30` (تحويل بنكي) وهو الحالة الغالبة في فاتورة B2B، ويمكن ضبط `invoice.payment_means_code` على رمز آخر من قائمة UN/CEFACT 4461 مثل `10` للنقد. فحص BR-49 عند ZATCA يرفض الفاتورة الضريبية بدون هذا العنصر، فليس اختيارياً هنا.

كل بند يحمل `unit_code` والافتراضي `PCE` (قطعة). استخدم رمز UN/ECE المناسب للبند، مثل `HUR` للساعات و`KGM` للكيلوجرام و`MTQ` للمتر المكعب.

### فاتورة ضريبية مبسطة (B2C)

نفس المصفوفة مع ثلاثة تغييرات: `type_name` تصبح `0200000`، و`supply_date` يمكن حذفها، وقسم المشتري يمكن أن يكون فارغاً في حالة عميل نقدي. لكن البناء يُخرج `cac:AccountingCustomerParty` دائماً، فمرّر اسم مشتري لتجنّب عنصر `cbc:RegistrationName` فارغاً.

```php
$values['invoice']['type_name'] = '0200000';
$values['buyer'] = ['name' => 'عميل نقدي', 'country_code' => 'SA'];
$simplifiedXml = (new InvoiceBuilder())->build(InvoiceData::fromArray($values));
```

الفاتورة المبسطة تُبلَّغ ولا تُقاص، ويجب أن يحمل رمز QR الحقل التاسع (توقيع الشهادة) وأن يُطبع على الإيصال.

### الإشعارات الدائنة والمدينة

الإشعار بالشكل نفسه مع رمز نوع مختلف ومرجع إلى الفاتورة التي يصححها. ZATCA تتوقع مبالغ موجبة في الإشعار، ورمز النوع هو الذي يحدد الاتجاه.

```php
$values['invoice']['billing_reference'] = 'INV-2026-0001'; // رقم الفاتورة المصحَّحة

$creditXml = (new InvoiceBuilder())->creditNote(InvoiceData::fromArray($values)); // 381
$debitXml  = (new InvoiceBuilder())->debitNote(InvoiceData::fromArray($values));  // 383
```

`billing_reference` مطلوب في الاثنين، والبناء يرمي `BR-KSA-56` بدونه. ونوع الفاتورة ما زال يأتي من `type_name`، فالإشعار الدائن الضريبي يستخدم `0100000` والمبسط يستخدم `0200000`. الإشعارات تُوقَّع وتُقاص أو تُبلَّغ مثل الفواتير تماماً، بـ `InvoiceSigner` ونداءات العميل نفسها.

فحوصات الالتزام عند ZATCA تتطلب فاتورة وإشعار مدين وإشعار دائن لكل نوع فاتورة معلن في CSR، فـ CSR من نوع `1100` يحتاج المستندات الستة. هذه الطرق الثلاث تنتجها.

### قيم السلسلة

```php
$first = InvoiceChain::first();                  // ICV 1 مع البذرة الموثقة
$next  = new InvoiceChain(2, $previousHash);     // $previousHash = $signed->hash للفاتورة السابقة
```

خصّص `icv` و`previous_hash` في معاملة واحدة لكل وحدة، واخزنهما مع UUID قبل الإرسال. وإعادة بناء XML يجب أن تستخدم القيم نفسها.

## التوقيع ورمز QR

```php
use Ahmedgamal\Zatca\Signing\InvoiceSigner;

$signed = (new InvoiceSigner())->sign($xml, $certificatePemOrToken, $privateKeyPem);

$signed->xml;   // XML موقّع، خزّن هذه البايتات كما هي
$signed->hash;  // SHA-256 بترميز Base64، وهو PIH للفاتورة التالية
$signed->qr;    // حمولة TLV بترميز Base64
$signed->stamp; // توقيع ECDSA بترميز Base64، الحقل السابع في QR
$signed->uuid;

$request = $signed->toRequest(); // حمولة الإرسال: XML بترميز Base64 والهاش وUUID
```

- المفتاح يجب أن يكون EC من نوع `secp256k1` ومطابقاً للشهادة. وشهادة الإنتاج تُستخدم بالمفتاح نفسه الذي وُلّد مع CSR.
- الشهادة يمكن أن تكون PEM أو Base64 خاماً أو صيغة الرمز المغلّف التي تصدرها ZATCA. أما المصادقة فتستخدم الرمز الخام كما صدر، وليس الشهادة المطبَّعة.
- خزّن XML الموقّع كما أعادته الحزمة بالضبط. إعادة تسلسله أو تنسيقه تغيّر الهاش، وZATCA تعيد حساب الهاش من البايتات المرسلة.
- الأخطاء تُرمى كـ `DomainException` باسم مرحلة ثابت: `xml` أو `certificate` أو `key_pair` أو `xml_signature` أو `integrity`. ولا تُعاد بيانات التشفير في الرسالة.

رمز QR للمرحلة الأولى، للمستندات غير المربوطة بعد مع ZATCA:

```php
use Ahmedgamal\Zatca\Qr\QrCode;
$phase1 = QrCode::phase1('شركة المثال للتجارة', '311111111111113', '2026-12-29T18:30:00Z', '1150.00', '150.00');
```

قواعد TLV التي تفرضها الحزمة: بايت واحد للوسم وبايت واحد للطول، فالقيمة الأطول من 255 بايت مرفوضة؛ وBase64 قانوني؛ ووسوم تصاعدية فريدة. الحقلان 6 و7 يحملان نص Base64، والحقل 8 يحمل بايتات المفتاح العام بصيغة DER، والحقل 9 يحمل بايتات توقيع الشهادة ويظهر في الفاتورة المبسطة فقط.

## الإرسال

```php
use Ahmedgamal\Zatca\Api\ZatcaClient;

$client = app(ZatcaClient::class);

// الفاتورة الضريبية: مقاصة قبل وصول الفاتورة إلى العميل
$clearance = $client->clearance($signed->toRequest(), $productionCredentials);
if ($clearance->accepted) {
    $clearedXml = base64_decode($clearance->clearedInvoice, true); // XML مختوم من ZATCA، وهذا ما يُسلَّم للمشتري
}

// الفاتورة المبسطة: إبلاغ خلال 24 ساعة من الإصدار
$reporting = $client->reporting($signed->toRequest(), $productionCredentials);
$reporting->accepted;
```

الطلبات تحمل `Authorization: Basic base64(rawToken:secret)` و`Accept-Version: V2` و`Accept-Language: en`، ومع المقاصة ترويسة `Clearance-Status: 1` ومع الإبلاغ `0`. أما فحص فاتورة الالتزام فيرسل `Accept-Version: v2` فقط. والجسم يحمل `invoiceHash` و`uuid` و`invoice` بترميز Base64.

## قراءة الردود

`InvoiceResponse` يفصل ثلاثة أشياء: `received` (وصل حكم قابل للقراءة)، و`accepted` (نجحت العملية)، و`status` (`PASS` أو `WARNING` أو `FAIL` أو `UNKNOWN`).

| الحالة | `reason` | المعنى |
| --- | --- | --- |
| HTTP 401 | `auth_failed` | الرمز أو السر مرفوض، أو بيانات اعتماد من بيئة أخرى. |
| HTTP 403 | `forbidden` | بيانات الاعتماد صحيحة لكن العملية غير مسموحة. |
| HTTP 406 | `invalid_version_header` | `Accept-Version` ناقص أو خاطئ. |
| HTTP 409 | `conflict` | تعارض، راجع الحالة قبل إعادة الإرسال. |
| HTTP 429 | `rate_limited` | تجاوز حد الطلبات، ولا إعادة محاولة تلقائية. |
| HTTP 5xx | `server_error` | خلل من جهة ZATCA. |
| خطأ اتصال | `request_failed` مع `errorCategory = network_timeout` | لا حكم. الفاتورة قد تكون سُجلت أو لم تُسجل. |
| HTTP 303 | `wrong_document_type` | المسار غير مناسب لنوع المستند: فاتورة ضريبية أُرسلت للإبلاغ، أو مبسطة أُرسلت للمقاصة. |
| HTTP 400 مع أخطاء تحقق | `received = true` و`accepted = false` و`FAIL` | رُفضت في التحقق. الأكواد في `messages`. |
| جسم غير صالح | `unknown_response` | لا يمكن استنتاج قبول. |

أكواد التحقق تبقى كما ترسلها ZATCA (`BR-KSA-37` و`Missing-QR-Code` و`Invalid-UUID` وغيرها). اقرأ `code` و`category` و`severity` و`message` في كل `ValidationMessage`. لا شيء يُترجم إلى قاموس مخترع، والأكواد غير المعروفة تبقى ظاهرة.

نجاح فحص الالتزام هو فحص التزام وليس قبولاً. المقاصة تحتاج `clearanceStatus = CLEARED` وXML مختوماً صالحاً. والإبلاغ يحتاج `reportingStatus = REPORTED`. نجاح التحقق وحده لا يكفي، والمحلل يفرض ذلك.

## حل المشكلات

**401 في أول نداء.** افحص ثلاثة أشياء: أن الرمز هو `binarySecurityToken` كما صدر (ولا يحتوي نقطتين)، وأن السر يخص هذا الرمز، وأن جذر الواجهة يطابق البيئة التي صدرت فيها الشهادة.

**404 في كل نداء.** جذر الواجهة ينقصه بادئة البيئة. استخدم الجذور الكاملة في جدول البيئات.

**406 `invalid_version_header`.** ترويسة `Accept-Version` لم تصل إلى ZATCA. لا تحذف الترويسات في Proxy أو عميل HTTP مخصص.

**BR-49 في فاتورة ضريبية.** البناء يُخرج `cbc:PaymentMeansCode` دائماً، فوصول BR-49 من ZATCA يعني أن XML عُدّل بعد `build()` أو أن المستند بُني يدوياً. وقّع ما يعيده البناء.

**BR-KSA-15 في فاتورة ضريبية.** `supply_date` مطلوب والبناء يرمي قبل التوقيع، فوصول BR-KSA-15 من بعيد يعني أن التاريخ أُزيل بعد البناء.

**BR-KSA-37 وBR-KSA-64 وBR-KSA-66 وBR-KSA-67.** أصبحت تُرفض محلياً مع اسم القاعدة في الرسالة: رقم المبنى 4 أرقام، والرقم الإضافي 4 أرقام، والرمز البريدي للبائع 5 أرقام، وللمشتري 5 أرقام إذا كانت الدولة `SA`.

**BR-KSA-40 وBR-KSA-44 وBR-KSA-14.** محلية أيضاً: الرقم الضريبي 15 رقماً يبدأ وينتهي بـ `3`، وأرقام الهوية بحروف وأرقام فقط.

**`ZATCA invoice signing failed [certificate]`.** الشهادة المخزنة ليست شهادة: رمز مقتطع، أو PEM بترويسات خاطئة، أو سر أُلصق مكان الرمز. الحزمة تقبل PEM وBase64 الخام وصيغة الرمز المغلّف، ولا تقبل غيرها.

**`ZATCA invoice signing failed [key_pair]`.** المفتاح ليس `secp256k1` أو لا يخص الشهادة. شهادة الإنتاج تُستخدم بمفتاح CSR لا بمفتاح جديد.

**`ZATCA invoice signing failed [integrity]`.** تغيّر XML بين حساب الهاش والتوقيع، وغالباً لأن النص عُدّل بعد رجوع `sign()`. أي تعديل، بما فيه إضافة بيانات السداد، يجب أن يحدث قبل التوقيع.

**مشاكل QR.** الحقلان 6 و7 نص Base64، والحقل 8 بايتات DER خام، والحقل 9 لا يظهر إلا في الفاتورة المبسطة. أي قارئ يتوقع 32 بايت خاماً في الحقل السادس سيعرض رموزاً غير مفهومة، وهذه صيغة التبادل التي تستخدمها تطبيقات ZATCA وليست خطأً. وإذا رمت `Tlv` استثناءً بسبب قيمة أطول من 255 بايت، فاسم البائع أو أحد المبالغ أطول من أن يسعه حقل طول من بايت واحد.

**UUID مكرر أو ICV مكرر.** ZATCA ترفض UUID معاداً أو عدّاداً معاداً في السلسلة. ولّد UUID مرة واحدة، وخصّص ICV مرة واحدة، واخزنهما قبل الإرسال، ولا تعيد توليدهما عند إعادة المحاولة.

**فاتورة مرفوضة بكود لا تعرفه.** احفظ الكود والرسالة، فهما نص ZATCA نفسه. `messages` القائمة الكاملة، و`errors()` و`warnings()` عرض مُصفّى منها.

**الساعة والمنطقة الزمنية.** `issue_time` يجب أن تكون UTC وبحرف `Z`، ووقت QR يُبنى من `issue_date` و`issue_time`، فسيرفر بمنطقة زمنية خاطئة ينتج وقتاً لا يطابق الفاتورة. اضبط منطقة التطبيق وحوّل إلى UTC صراحةً.

**`ZATCA API is disabled` مع أن المتغير مضبوط.** الفحص صارم: `ZATCA_API_ENABLED` يجب أن تكون `true`، وليس `1` ولا `"yes"`.

**CSR مرفوض بسبب الوحدة التنظيمية.** إذا كان الرقم الحادي عشر من الرقم الضريبي `1`، فـ ZATCA تتوقع رقم فرع من 10 أرقام. استخدم أرقاماً لا اسم فرع.

**انتهاء المهلة في المقاصة.** لا تعد الإرسال بـ UUID جديد. استعلم عن الحالة أو أعد إرسال المستند الموقّع نفسه، لأن المستند الثاني فاتورة ثانية.

## الاختبارات

الاختبارات تعطّل كل نداء HTTP بـ `Http::fake()` و`Http::preventStrayRequests()`، وتعيد حساب هاش الفاتورة بشكل مستقل، وتتحقق من توقيع EC بـ OpenSSL، وتفحص الشهادة ورمز QR المضمّنين. المفاتيح والشهادات تُولَّد في الذاكرة ولا تُحفظ في المستودع.

`SchemaTest` يتحقق من الفاتورة الضريبية والمبسطة والإشعارين الموقّعين على مخطط UBL 2.1 الرسمي. المخطط غير محفوظ في المستودع: خط التكامل ينزّله إلى `tests/Fixtures/ubl` قبل تشغيل الاختبارات، ويتخطاه الاختبار عند غيابه. و`KsaRulesTest` يغطي القواعد التي تُفحص محلياً (BR-49 وBR-KSA-15 وBR-KSA-56 وBR-KSA-14 وBR-KSA-37/40/44/63/64/65/66/67) وتحويل 303 وإخفاء بيانات المستند الموقّع.

خط التكامل يعمل على PHP 8.2 و8.3 و8.4، وعلى مهمة منفصلة لـ Laravel 13. ولا يزال Schematron وSDK الخاصان بـ ZATCA غير مشغّلين، ولم يُرسل شيء إلى بيئة ZATCA حقيقية.

```bash
composer install
composer test
composer format:check
php examples/demo.php
```

## مسؤولياتك أنت كمكامل

- التصنيف الضريبي وفئة الضريبة وأسباب الإعفاء وصحة الفاتورة نظاماً.
- ترقيم الفواتير وتخصيص ICV وسلسلة الهاش والأقفال حولها.
- تخزين بيانات الاعتماد وتشفيرها وتدويرها والتحكم في الوصول إليها.
- اختيار المقاصة أو الإبلاغ لكل مستند، ونافذة الإبلاغ (24 ساعة).
- إعادة المحاولة والتسوية بعد رد غير محسوم.
- طباعة رمز QR على الفاتورة المبسطة.

## المؤلف

أحمد جمال

- GitHub: https://github.com/ahmed-gamal-dev
- LinkedIn: https://www.linkedin.com/in/wzcoder/
- Packagist: https://packagist.org/packages/ahmedgamal/laravel-zatca

## مراجع

- بوابة الفوترة الإلكترونية: https://zatca.gov.sa/ar/E-Invoicing
- معيار تنفيذ XML (ربط UBL والقواعد): https://zatca.gov.sa/ar/E-Invoicing/SystemsDevelopers/Documents/20220624_ZATCA_Electronic_Invoice_XML_Implementation_Standard_vF.pdf
- معايير تنفيذ الخصائص الأمنية (QR والهاش والختم): https://zatca.gov.sa/ar/E-Invoicing/SystemsDevelopers/Documents/20220624_ZATCA_Electronic_Invoice_Security_Features_Implementation_Standards.pdf
- دليل بوابة المطورين (مسار الواجهات): https://zatca.gov.sa/en/E-Invoicing/Introduction/Guidelines/Documents/DEVELOPER-PORTAL-MANUAL.pdf

## الرخصة

MIT. إشعارات الأطراف الثالثة للمساعدات المأخوذة في التوقيع موجودة في [THIRD_PARTY_NOTICES.md](THIRD_PARTY_NOTICES.md).
