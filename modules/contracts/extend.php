<?php
include '../../config/db.php';

$id = (int)($_GET['id'] ?? 0);
if (!$id) { header('Location: index.php'); exit; }

$contract = $conn->query("
    SELECT c.*, cl.name client_name, cl.phone client_phone
    FROM contracts c
    JOIN clients cl ON c.client_id = cl.id
    WHERE c.id = $id AND c.status = 'active'
")->fetch_assoc();

if (!$contract) {
    header('Location: view.php?id=' . $id . '&err=notactive');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $new_end_date = trim($_POST['new_end_date'] ?? '');

    if (!$new_end_date || $new_end_date <= $contract['end_date']) {
        $error = 'تاريخ التمديد يجب أن يكون بعد تاريخ انتهاء العقد الحالي (' . $contract['end_date'] . ').';
    } else {
        $old_days = max(1, (strtotime($contract['end_date']) - strtotime($contract['start_date'])) / 86400);
        $new_days = max(1, (strtotime($new_end_date) - strtotime($contract['start_date'])) / 86400);
        $extra_days = $new_days - $old_days;

        // Calculate additional cost from all contract items
        $items_res = $conn->query("SELECT qty, price FROM contract_items WHERE contract_id = $id");
        $added_total = 0;
        while ($item = $items_res->fetch_assoc()) {
            $added_total += $item['qty'] * $item['price'] * $extra_days;
        }

        $new_total = $contract['total'] + $added_total;

        // Update contract end date and total
        $stmt = $conn->prepare("UPDATE contracts SET end_date = ?, total = ? WHERE id = ?");
        $stmt->bind_param('sdi', $new_end_date, $new_total, $id);
        $stmt->execute();

        // Update linked invoice total
        $conn->query("UPDATE invoices SET total = $new_total WHERE contract_id = $id");

        // Log amendment
        $old_end = $contract['end_date'];
        $notes = "تمديد العقد من {$old_end} إلى {$new_end_date} بإضافة {$extra_days} يوم إضافي، قيمة التمديد: " . number_format($added_total, 2) . " ر.س";
        $notes_esc = $conn->real_escape_string($notes);
        $conn->query("INSERT INTO contract_amendments
            (contract_id, amendment_type, old_end_date, new_end_date, added_total, notes)
            VALUES($id, 'extension', '$old_end', '$new_end_date', $added_total, '$notes_esc')");

        header("Location: view.php?id=$id&extended=1");
        exit;
    }
}

$days = max(1, (strtotime($contract['end_date']) - strtotime($contract['start_date'])) / 86400);
$items_res2 = $conn->query("SELECT ci.qty, ci.price, e.name equip_name FROM contract_items ci JOIN equipment e ON ci.equipment_id=e.id WHERE ci.contract_id=$id");
$items_arr = [];
while ($row = $items_res2->fetch_assoc()) $items_arr[] = $row;

// Daily rate total across all items
$daily_rate = 0;
foreach ($items_arr as $it) $daily_rate += $it['qty'] * $it['price'];

include '../../templates/header.php';
?>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4><i class="bi bi-calendar-plus text-primary me-2"></i> تمديد العقد رقم #<?= $id ?></h4>
  <a href="view.php?id=<?= $id ?>" class="btn btn-outline-secondary">
    <i class="bi bi-arrow-right me-1"></i> رجوع
  </a>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="row g-3">
  <!-- Left: Form -->
  <div class="col-md-7">
    <div class="card">
      <div class="card-header bg-primary text-white fw-bold">
        <i class="bi bi-calendar-range me-1"></i> بيانات التمديد
      </div>
      <div class="card-body">
        <form method="post" id="extendForm">

          <div class="row g-3 mb-3">
            <div class="col-6">
              <label class="form-label fw-bold text-muted">تاريخ انتهاء العقد الحالي</label>
              <input type="text" class="form-control bg-light" value="<?= $contract['end_date'] ?>" readonly>
            </div>
            <div class="col-6">
              <label class="form-label fw-bold">تاريخ الانتهاء الجديد <span class="text-danger">*</span></label>
              <input type="date" name="new_end_date" id="new_end_date" class="form-control"
                     min="<?= date('Y-m-d', strtotime($contract['end_date'] . ' +1 day')) ?>" required>
            </div>
          </div>

          <!-- Preview -->
          <div id="preview" class="alert alert-info d-none">
            <div class="row text-center">
              <div class="col-4">
                <div class="fw-bold fs-5" id="prev_days">—</div>
                <small class="text-muted">أيام التمديد</small>
              </div>
              <div class="col-4">
                <div class="fw-bold fs-5 text-success" id="prev_added">—</div>
                <small class="text-muted">القيمة المضافة</small>
              </div>
              <div class="col-4">
                <div class="fw-bold fs-5 text-primary" id="prev_new_total">—</div>
                <small class="text-muted">الإجمالي الجديد</small>
              </div>
            </div>
          </div>

          <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-success px-4">
              <i class="bi bi-check-circle me-1"></i> تأكيد التمديد
            </button>
            <a href="view.php?id=<?= $id ?>" class="btn btn-secondary">إلغاء</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Right: Current Contract Summary -->
  <div class="col-md-5">
    <div class="card">
      <div class="card-header fw-bold"><i class="bi bi-info-circle me-1"></i> ملخص العقد الحالي</div>
      <div class="card-body">
        <table class="table table-borderless table-sm mb-0">
          <tr><td class="text-muted">العميل</td><td><strong><?= htmlspecialchars($contract['client_name']) ?></strong></td></tr>
          <tr><td class="text-muted">تاريخ البداية</td><td><?= $contract['start_date'] ?></td></tr>
          <tr><td class="text-muted">تاريخ الانتهاء</td><td><?= $contract['end_date'] ?></td></tr>
          <tr><td class="text-muted">المدة الحالية</td><td><?= $days ?> يوم</td></tr>
          <tr><td class="text-muted">المعدل اليومي</td><td class="text-primary fw-bold"><?= number_format($daily_rate, 2) ?> ر.س/يوم</td></tr>
          <tr><td class="text-muted">إجمالي العقد</td><td class="fw-bold"><?= number_format($contract['total'], 2) ?> ر.س</td></tr>
        </table>
        <hr>
        <small class="text-muted fw-bold">المعدات في العقد:</small>
        <ul class="mb-0 mt-1">
          <?php foreach ($items_arr as $it): ?>
          <li class="small"><?= htmlspecialchars($it['equip_name']) ?> × <?= $it['qty'] ?> — <?= number_format($it['price'], 2) ?> ر.س/يوم</li>
          <?php endforeach; ?>
        </ul>
      </div>
    </div>
  </div>
</div>

<script>
const oldEndDate  = '<?= $contract['end_date'] ?>';
const dailyRate   = <?= $daily_rate ?>;
const currentTotal = <?= $contract['total'] ?>;

document.getElementById('new_end_date').addEventListener('change', function () {
    const newEnd = this.value;
    if (!newEnd || newEnd <= oldEndDate) {
        document.getElementById('preview').classList.add('d-none');
        return;
    }
    const oldMs  = new Date(oldEndDate).getTime();
    const newMs  = new Date(newEnd).getTime();
    const extraDays = Math.round((newMs - oldMs) / 86400000);
    const added  = extraDays * dailyRate;
    const newTotal = currentTotal + added;

    document.getElementById('prev_days').textContent      = extraDays + ' يوم';
    document.getElementById('prev_added').textContent     = added.toFixed(2) + ' ر.س';
    document.getElementById('prev_new_total').textContent = newTotal.toFixed(2) + ' ر.س';
    document.getElementById('preview').classList.remove('d-none');
});
</script>

<?php include '../../templates/footer.php'; ?>
