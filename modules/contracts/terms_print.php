<?php
include '../../config/db.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) die('رقم العقد غير صحيح.');

$contract = $conn->query("
    SELECT c.*, cl.name client_name, cl.phone client_phone, cl.address client_address
    FROM contracts c
    JOIN clients cl ON c.client_id = cl.id
    WHERE c.id = $id
")->fetch_assoc();

if (!$contract) die('العقد غير موجود.');

$company_name = getSetting($conn, 'company_name') ?: 'مؤسسة الجود للسقالات';
$vat_number   = getSetting($conn, 'vat_number');
$company_phone= getSetting($conn, 'company_phone');

$items_res = $conn->query("
    SELECT ci.qty, ci.price, e.name equip_name
    FROM contract_items ci
    JOIN equipment e ON ci.equipment_id = e.id
    WHERE ci.contract_id = $id
");
$items_arr = [];
while ($row = $items_res->fetch_assoc()) $items_arr[] = $row;

$days = max(1, (strtotime($contract['end_date']) - strtotime($contract['start_date'])) / 86400);

// Fetch amendments (extensions & extra equipment)
$amend_res = $conn->query("
    SELECT * FROM contract_amendments WHERE contract_id = $id ORDER BY created_at ASC
");
$amendments = [];
while ($a = $amend_res->fetch_assoc()) $amendments[] = $a;
?>
<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
<meta charset="UTF-8">
<title>وثيقة الشروط والأحكام - عقد رقم #<?= str_pad($id, 5, '0', STR_PAD_LEFT) ?></title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Cairo:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.rtl.min.css">
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
<style>
  body { font-family: 'Cairo', sans-serif; padding: 30px; background: white; font-size: 13.5px; line-height: 1.9; color: #1a1a1a; }
  .company-header { border-bottom: 3px solid #1a1a2e; padding-bottom: 15px; margin-bottom: 25px; }
  .doc-title { background: #1a1a2e; color: white; text-align: center; padding: 10px 20px; border-radius: 6px; margin-bottom: 20px; }
  .section-title { font-weight: 800; font-size: 14px; background: #f0f4ff; border-right: 4px solid #1a1a2e; padding: 6px 12px; margin-top: 22px; margin-bottom: 10px; border-radius: 0 4px 4px 0; }
  .clause { display: flex; gap: 8px; margin-bottom: 7px; padding: 4px 6px; }
  .clause:hover { background: #fafafa; }
  .clause-num { font-weight: 800; color: #c0392b; min-width: 28px; flex-shrink: 0; }
  .clause-text { flex: 1; }
  .info-box { background: #f8f9fa; border: 1px solid #dee2e6; border-radius: 8px; padding: 15px 20px; margin-bottom: 20px; }
  .info-label { font-weight: 700; color: #555; min-width: 160px; display: inline-block; }
  .equip-table th { background: #1a1a2e !important; color: white !important; font-weight: 600; }
  .signature-area { margin-top: 40px; }
  .signature-box { border: 1.5px solid #333; border-radius: 8px; padding: 18px 15px; text-align: center; min-height: 120px; position: relative; }
  .signature-box .sig-name { font-weight: 700; font-size: 15px; margin-bottom: 4px; }
  .signature-box .sig-line { border-top: 1px dashed #999; margin-top: 50px; padding-top: 6px; font-size: 11px; color: #777; }
  .amendment-badge { background: #fff3cd; border: 1px solid #ffc107; border-radius: 4px; padding: 3px 8px; font-size: 12px; }
  .footer-note { border-top: 1px solid #ccc; margin-top: 30px; padding-top: 10px; font-size: 11.5px; color: #666; text-align: center; }
  @media print {
    @page { margin: 12mm 15mm; size: A4; }
    .no-print { display: none !important; }
    body { padding: 0; font-size: 13px; }
    .signature-area { page-break-inside: avoid; }
  }
</style>
</head>
<body>

<!-- Company Header -->
<div class="company-header d-flex justify-content-between align-items-start">
  <div>
    <h4 class="mb-0 fw-bold"><?= htmlspecialchars($company_name) ?></h4>
    <?php if ($company_phone): ?>
    <small class="text-muted">هاتف: <?= htmlspecialchars($company_phone) ?></small><br>
    <?php endif; ?>
    <?php if ($vat_number): ?>
    <small class="text-muted">الرقم الضريبي: <?= htmlspecialchars($vat_number) ?></small>
    <?php endif; ?>
  </div>
  <div class="text-start">
    <div class="fw-bold fs-6">وثيقة الشروط والأحكام</div>
    <div class="text-primary fw-bold">عقد رقم: <?= str_pad($id, 5, '0', STR_PAD_LEFT) ?></div>
    <small class="text-muted">تاريخ الإصدار: <?= date('Y-m-d') ?></small>
  </div>
</div>

<div class="doc-title">
  <h5 class="mb-0 fw-bold">وثيقة الشروط والأحكام الخاصة بعقد إيجار المعدات والسقالات</h5>
</div>

<!-- Parties Info -->
<div class="info-box">
  <div class="row">
    <div class="col-md-6">
      <div><span class="info-label">الطرف الأول (المؤجر):</span> <?= htmlspecialchars($company_name) ?></div>
      <div><span class="info-label">الطرف الثاني (المستأجر):</span> <?= htmlspecialchars($contract['client_name']) ?></div>
      <div><span class="info-label">جوال المستأجر:</span> <?= htmlspecialchars($contract['client_phone']) ?></div>
      <?php if ($contract['client_address']): ?>
      <div><span class="info-label">العنوان:</span> <?= htmlspecialchars($contract['client_address']) ?></div>
      <?php endif; ?>
    </div>
    <div class="col-md-6">
      <div><span class="info-label">رقم العقد:</span> <?= str_pad($id, 5, '0', STR_PAD_LEFT) ?></div>
      <div><span class="info-label">تاريخ بداية العقد:</span> <?= $contract['start_date'] ?></div>
      <div><span class="info-label">تاريخ انتهاء العقد:</span> <?= $contract['end_date'] ?></div>
      <div><span class="info-label">مدة العقد:</span> <?= $days ?> يوم</div>
      <div><span class="info-label">إجمالي قيمة العقد:</span> <strong><?= number_format($contract['total'], 2) ?> ر.س</strong></div>
    </div>
  </div>
</div>

<!-- Equipment List -->
<div class="section-title">أولاً: المعدات المؤجرة</div>
<table class="table table-bordered equip-table mb-1">
  <thead>
    <tr><th style="width:40px">#</th><th>اسم المعدة</th><th style="width:80px">الكمية</th><th style="width:140px">السعر/اليوم</th><th style="width:150px">الإجمالي الفرعي</th></tr>
  </thead>
  <tbody>
    <?php foreach ($items_arr as $idx => $item): ?>
    <tr>
      <td><?= $idx + 1 ?></td>
      <td><?= htmlspecialchars($item['equip_name']) ?></td>
      <td class="text-center"><?= $item['qty'] ?></td>
      <td><?= number_format($item['price'], 2) ?> ر.س</td>
      <td class="fw-bold"><?= number_format($item['qty'] * $item['price'] * $days, 2) ?> ر.س</td>
    </tr>
    <?php endforeach; ?>
  </tbody>
  <tfoot class="table-light">
    <tr>
      <td colspan="4" class="text-end fw-bold">الإجمالي:</td>
      <td class="fw-bold"><?= number_format($contract['total'], 2) ?> ر.س</td>
    </tr>
  </tfoot>
</table>
<?php if (!empty($amendments)): ?>
<small class="text-muted d-block mb-3">* يشمل الإجمالي أي تعديلات أو ملاحق تمت على العقد.</small>
<?php endif; ?>

<!-- Section 2: Delivery -->
<div class="section-title">ثانياً: شروط التسليم والاستلام</div>
<div class="clause"><span class="clause-num">1.</span><span class="clause-text">يلتزم الطرف الأول بتسليم المعدات المذكورة أعلاه في حالة جيدة وصالحة للاستخدام، وفي الموعد والموقع المتفق عليه.</span></div>
<div class="clause"><span class="clause-num">2.</span><span class="clause-text">في حال تأخر الطرف الأول عن تسليم المعدات لأسباب تعود إليه، يحق للطرف الثاني المطالبة بخصم من إجمالي قيمة العقد بنسبة <strong>1% عن كل يوم تأخير</strong> لمدة أقصاها عشرة (10) أيام.</span></div>
<div class="clause"><span class="clause-num">3.</span><span class="clause-text">إذا تجاوز التأخير عشرة (10) أيام دون مبرر مقبول، يحق للطرف الثاني فسخ العقد واسترداد كامل المبالغ المدفوعة دون أي غرامة.</span></div>
<div class="clause"><span class="clause-num">4.</span><span class="clause-text">يلتزم الطرف الثاني باستلام المعدات والتحقق من سلامتها وتطابقها مع بنود العقد فور التسليم، ويعتبر سكوته قبولاً ضمنياً بحالة المعدات بعد مرور 24 ساعة من التسليم.</span></div>

<!-- Section 3: Loss & Damage -->
<div class="section-title">ثالثاً: ضياع المعدات أو تلفها</div>
<div class="clause"><span class="clause-num">5.</span><span class="clause-text">يتحمل الطرف الثاني كامل المسؤولية المالية والقانونية عن أي معدة تضيع أو تتلف كلياً أو جزئياً خلال فترة الإيجار، سواء بسبب إهمال أو سوء استخدام أو أي سبب آخر.</span></div>
<div class="clause"><span class="clause-num">6.</span><span class="clause-text">في حال <strong>فقدان معدة أو تلفها كلياً</strong>، يلتزم الطرف الثاني بسداد قيمتها السوقية الجديدة وقت الاستبدال، بالإضافة إلى ما تبقى من أجرة إيجار تلك المعدة حتى انتهاء العقد.</span></div>
<div class="clause"><span class="clause-num">7.</span><span class="clause-text">في حال <strong>فقدان جزء من معدة أو تلفها جزئياً</strong>، يلتزم الطرف الثاني بتكلفة إصلاح أو استبدال الجزء التالف/المفقود وفق السعر السائد في السوق، ويُقدَّر ذلك من قِبل الطرف الأول بعد المعاينة.</span></div>
<div class="clause"><span class="clause-num">8.</span><span class="clause-text">يحق للطرف الأول مطالبة الطرف الثاني بدفع تعويض فوري عند اكتشاف الضياع أو التلف، ولا يُخل ذلك بحق الطرف الأول في المطالبة بكامل حقوقه قانونياً.</span></div>
<div class="clause"><span class="clause-num">9.</span><span class="clause-text">لا تعفي حالات القوة القاهرة الطرف الثاني من المسؤولية ما لم يُثبتها بوثائق رسمية معتمدة، ويُبت في ذلك بالتراضي أو بالجهات المختصة.</span></div>

<!-- Section 4: Return -->
<div class="section-title">رابعاً: إعادة المعدات عند انتهاء العقد</div>
<div class="clause"><span class="clause-num">10.</span><span class="clause-text">يلتزم الطرف الثاني بإعادة جميع المعدات في نهاية مدة العقد في الحالة ذاتها التي استلمها عليها مع مراعاة الاستهلاك الطبيعي المعقول وبحسب طبيعة المعدات.</span></div>
<div class="clause"><span class="clause-num">11.</span><span class="clause-text">في حال تأخر الطرف الثاني في إعادة المعدات عن الموعد المحدد، <strong>يُحتسب إيجار يومي إضافي بنفس السعر الوارد في العقد</strong> عن كل يوم تأخير، وتستمر مسؤوليته عن المعدات حتى استردادها.</span></div>
<div class="clause"><span class="clause-num">12.</span><span class="clause-text">لا يُعتبر العقد منتهياً رسمياً إلا بعد استلام الطرف الأول لكامل المعدات وتسوية جميع المستحقات المالية.</span></div>

<!-- Section 5: Extension & Extra Equipment -->
<div class="section-title">خامساً: تمديد العقد وإضافة المعدات</div>
<div class="clause"><span class="clause-num">13.</span><span class="clause-text">يحق للطرف الثاني طلب <strong>تمديد مدة العقد</strong> خلال فترة سريانه، ويكون التمديد بموافقة الطرف الأول خطياً وبنفس شروط وأسعار هذا العقد، وتُحتسب قيمة التمديد بضرب المبلغ اليومي في عدد أيام التمديد.</span></div>
<div class="clause"><span class="clause-num">14.</span><span class="clause-text">يحق للطرف الثاني طلب <strong>إضافة معدات جديدة</strong> للعقد خلال فترة سريانه، وتُحسب قيمة المعدات المضافة على أساس سعرها اليومي مضروباً في عدد الأيام المتبقية من العقد وقت الإضافة.</span></div>
<div class="clause"><span class="clause-num">15.</span><span class="clause-text">يُعدّ كل تمديد أو إضافة ملحقاً رسمياً لا يتجزأ من هذا العقد ويسري بنفس قوته القانونية، ويتضمن توقيع الطرفين.</span></div>
<div class="clause"><span class="clause-num">16.</span><span class="clause-text">في حال وجود ملاحق سابقة على هذا العقد، تُعدّ جميعها جزءاً لا يتجزأ من الاتفاقية الأصلية.</span></div>

<!-- Section 6: Payments -->
<div class="section-title">سادساً: شروط الدفع</div>
<div class="clause"><span class="clause-num">17.</span><span class="clause-text">تُسدد قيمة العقد وفق ما هو متفق عليه، ولا يحق للطرف الثاني تأخير الدفع بحجة وجود نزاع على جزء من العقد ما لم يُبت في النزاع رسمياً.</span></div>
<div class="clause"><span class="clause-num">18.</span><span class="clause-text">في حال التأخر عن السداد، يحق للطرف الأول إيقاف تقديم الخدمة واسترداد المعدات دون الإخلال بحقه في المطالبة بالمبالغ المستحقة.</span></div>

<!-- Section 7: General -->
<div class="section-title">سابعاً: أحكام عامة</div>
<div class="clause"><span class="clause-num">19.</span><span class="clause-text">يخضع هذا العقد وهذه الوثيقة للأنظمة والقوانين المعمول بها في المملكة العربية السعودية.</span></div>
<div class="clause"><span class="clause-num">20.</span><span class="clause-text">في حال نشوء أي نزاع، يسعى الطرفان أولاً إلى التسوية الودية خلال (14) يوم عمل، وإلا أُحيل النزاع للجهات القضائية المختصة في المملكة.</span></div>
<div class="clause"><span class="clause-num">21.</span><span class="clause-text">هذه الوثيقة تُعدّ جزءاً لا يتجزأ من عقد الإيجار رقم <?= str_pad($id, 5, '0', STR_PAD_LEFT) ?> وتسري بنفس مدته وتنتهي بانتهائه أو بتمديده.</span></div>
<div class="clause"><span class="clause-num">22.</span><span class="clause-text">أي بند في هذه الوثيقة لا يتعارض مع بنود العقد الأصلي إلا إذا نُص صراحةً على خلاف ذلك في ملحق موقع من الطرفين.</span></div>

<?php if (!empty($amendments)): ?>
<!-- Amendments Log -->
<div class="section-title">ثامناً: الملاحق والتعديلات المسجلة</div>
<table class="table table-bordered table-sm">
  <thead class="table-secondary">
    <tr><th>#</th><th>نوع التعديل</th><th>التاريخ</th><th>التفاصيل</th><th>القيمة المضافة</th></tr>
  </thead>
  <tbody>
    <?php foreach ($amendments as $ai => $am): ?>
    <tr>
      <td><?= $ai + 1 ?></td>
      <td>
        <?php if ($am['amendment_type'] === 'extension'): ?>
        <span class="amendment-badge">تمديد العقد</span>
        <?php else: ?>
        <span class="amendment-badge">إضافة معدات</span>
        <?php endif; ?>
      </td>
      <td><?= date('Y-m-d', strtotime($am['created_at'])) ?></td>
      <td><?= htmlspecialchars($am['notes']) ?></td>
      <td class="fw-bold"><?= number_format($am['added_total'], 2) ?> ر.س</td>
    </tr>
    <?php endforeach; ?>
  </tbody>
</table>
<?php endif; ?>

<!-- Signature Area -->
<div class="signature-area">
  <p class="fw-bold mb-3 text-center" style="font-size:13px;">
    بالتوقيع أدناه، يُقرّ الطرفان بقراءة جميع بنود هذه الوثيقة وفهمها والموافقة عليها.
  </p>
  <div class="row g-4">
    <div class="col-md-5">
      <div class="signature-box">
        <div class="sig-name">الطرف الأول (المؤجر)</div>
        <div class="text-muted" style="font-size:13px;"><?= htmlspecialchars($company_name) ?></div>
        <div class="sig-line">التوقيع والختم الرسمي / التاريخ</div>
      </div>
    </div>
    <div class="col-md-2 d-flex align-items-center justify-content-center">
      <div class="text-muted fw-bold">و</div>
    </div>
    <div class="col-md-5">
      <div class="signature-box">
        <div class="sig-name">الطرف الثاني (المستأجر)</div>
        <div class="text-muted" style="font-size:13px;"><?= htmlspecialchars($contract['client_name']) ?></div>
        <div class="text-muted" style="font-size:12px;">جوال: <?= htmlspecialchars($contract['client_phone']) ?></div>
        <div class="sig-line">التوقيع / التاريخ</div>
      </div>
    </div>
  </div>
</div>

<div class="footer-note">
  صدرت هذه الوثيقة بتاريخ <?= date('Y-m-d') ?> &nbsp;|&nbsp; عقد رقم: <?= str_pad($id, 5, '0', STR_PAD_LEFT) ?> &nbsp;|&nbsp;
  <?= htmlspecialchars($company_name) ?>
  <?php if ($vat_number): ?>&nbsp;|&nbsp; الرقم الضريبي: <?= htmlspecialchars($vat_number) ?><?php endif; ?>
</div>

<div class="text-center mt-4 no-print">
  <button onclick="window.print()" class="btn btn-primary me-2">
    <i class="bi bi-printer me-1"></i> طباعة الوثيقة
  </button>
  <a href="view.php?id=<?= $id ?>" class="btn btn-secondary">
    <i class="bi bi-arrow-right me-1"></i> رجوع للعقد
  </a>
</div>

</body>
</html>
