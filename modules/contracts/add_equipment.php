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
    $equip_ids = $_POST['equipment_id'] ?? [];
    $qtys      = $_POST['item_qty'] ?? [];
    $prices    = $_POST['item_price'] ?? [];

    // Remaining days from today (or from contract start if not started yet)
    $today        = date('Y-m-d');
    $ref_start    = $today > $contract['start_date'] ? $today : $contract['start_date'];
    $remain_days  = max(1, (strtotime($contract['end_date']) - strtotime($ref_start)) / 86400);

    $added_total = 0;
    $valid_items = [];
    foreach ($equip_ids as $k => $eid) {
        if (!empty($eid)) {
            $qty   = (int)($qtys[$k] ?? 1);
            $price = (float)($prices[$k] ?? 0);
            if ($qty > 0 && $price > 0) {
                $added_total += $qty * $price * $remain_days;
                $valid_items[] = ['eid' => (int)$eid, 'qty' => $qty, 'price' => $price];
            }
        }
    }

    if (empty($valid_items)) {
        $error = 'الرجاء إضافة معدة واحدة على الأقل بكمية وسعر صحيحين.';
    } else {
        $new_total = $contract['total'] + $added_total;

        // Insert new contract items
        $stmt = $conn->prepare("INSERT INTO contract_items(contract_id, equipment_id, qty, price) VALUES(?, ?, ?, ?)");
        foreach ($valid_items as $vi) {
            $stmt->bind_param('iiid', $id, $vi['eid'], $vi['qty'], $vi['price']);
            $stmt->execute();
        }

        // Update contract total
        $conn->query("UPDATE contracts SET total = $new_total WHERE id = $id");

        // Update invoice total
        $conn->query("UPDATE invoices SET total = $new_total WHERE contract_id = $id");

        // Build notes summary
        $item_names = [];
        foreach ($valid_items as $vi) {
            $en = $conn->query("SELECT name FROM equipment WHERE id = {$vi['eid']}")->fetch_assoc();
            $item_names[] = ($en['name'] ?? 'معدة') . " × {$vi['qty']}";
        }
        $notes = "إضافة معدات: " . implode('، ', $item_names) . " — لمدة {$remain_days} يوم متبقي، قيمة مضافة: " . number_format($added_total, 2) . " ر.س";
        $notes_esc = $conn->real_escape_string($notes);
        $conn->query("INSERT INTO contract_amendments
            (contract_id, amendment_type, added_total, notes)
            VALUES($id, 'equipment', $added_total, '$notes_esc')");

        header("Location: view.php?id=$id&equipment_added=1");
        exit;
    }
}

// Fetch available equipment
$equip_res = $conn->query("SELECT id, name, price_day FROM equipment ORDER BY name");
$equip_list = [];
while ($e = $equip_res->fetch_assoc()) $equip_list[] = $e;

// Calculate remaining days
$today       = date('Y-m-d');
$ref_start   = $today > $contract['start_date'] ? $today : $contract['start_date'];
$remain_days = max(1, (strtotime($contract['end_date']) - strtotime($ref_start)) / 86400);

$days_total  = max(1, (strtotime($contract['end_date']) - strtotime($contract['start_date'])) / 86400);

include '../../templates/header.php';
?>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/css/tom-select.bootstrap5.min.css">
<style>
.ts-wrapper { direction: rtl; }
.ts-wrapper .ts-control { border-radius: 8px !important; padding: 6px 10px !important; min-height: 38px; }
.ts-wrapper .ts-dropdown { direction: rtl; text-align: right; }
</style>

<div class="d-flex justify-content-between align-items-center mb-3">
  <h4><i class="bi bi-tools text-success me-2"></i> إضافة معدات للعقد رقم #<?= $id ?></h4>
  <a href="view.php?id=<?= $id ?>" class="btn btn-outline-secondary">
    <i class="bi bi-arrow-right me-1"></i> رجوع
  </a>
</div>

<?php if ($error): ?>
<div class="alert alert-danger"><i class="bi bi-exclamation-circle me-1"></i> <?= htmlspecialchars($error) ?></div>
<?php endif; ?>

<div class="row g-3">
  <!-- Left: Form -->
  <div class="col-md-8">
    <div class="card">
      <div class="card-header bg-success text-white fw-bold">
        <i class="bi bi-plus-circle me-1"></i> المعدات المراد إضافتها
      </div>
      <div class="card-body">

        <div class="alert alert-info mb-3 py-2">
          <i class="bi bi-info-circle me-1"></i>
          الأيام المتبقية في العقد: <strong><?= $remain_days ?> يوم</strong> — ستُحسب قيمة المعدات الجديدة بناءً على هذه المدة.
        </div>

        <form method="post" id="addEquipForm">
          <div class="table-responsive">
            <table class="table table-bordered" id="itemsTable">
              <thead class="table-light">
                <tr>
                  <th>المعدة</th>
                  <th style="width:100px">الكمية</th>
                  <th style="width:150px">السعر/اليوم (ر.س)</th>
                  <th style="width:150px">الإجمالي (ر.س)</th>
                  <th style="width:45px"></th>
                </tr>
              </thead>
              <tbody id="itemsBody">
                <tr class="item-row">
                  <td>
                    <select name="equipment_id[]" class="equip-select">
                      <option value="">-- اختر المعدة --</option>
                      <?php foreach ($equip_list as $e): ?>
                      <option value="<?= $e['id'] ?>" data-price="<?= $e['price_day'] ?>">
                        <?= htmlspecialchars($e['name']) ?>
                      </option>
                      <?php endforeach; ?>
                    </select>
                  </td>
                  <td><input type="number" name="item_qty[]" class="form-control item-qty" value="1" min="1" onchange="calcRow(this)"></td>
                  <td><input type="number" name="item_price[]" class="form-control item-price" step="0.01" min="0" onchange="calcRow(this)"></td>
                  <td><input type="text" class="form-control row-total bg-light" readonly value="0.00"></td>
                  <td>
                    <button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)">
                      <i class="bi bi-trash"></i>
                    </button>
                  </td>
                </tr>
              </tbody>
              <tfoot class="table-light">
                <tr>
                  <td colspan="3" class="text-end fw-bold">إجمالي الإضافة:</td>
                  <td><input type="text" id="grandTotal" class="form-control fw-bold bg-warning" readonly value="0.00"></td>
                  <td></td>
                </tr>
              </tfoot>
            </table>
          </div>

          <button type="button" class="btn btn-outline-primary btn-sm mb-4" onclick="addRow()">
            <i class="bi bi-plus-circle me-1"></i> إضافة سطر
          </button>

          <div class="d-flex gap-2">
            <button type="submit" class="btn btn-success px-4">
              <i class="bi bi-save me-1"></i> حفظ الإضافة
            </button>
            <a href="view.php?id=<?= $id ?>" class="btn btn-secondary">إلغاء</a>
          </div>
        </form>
      </div>
    </div>
  </div>

  <!-- Right: Contract Info -->
  <div class="col-md-4">
    <div class="card">
      <div class="card-header fw-bold"><i class="bi bi-file-earmark-text me-1"></i> بيانات العقد</div>
      <div class="card-body">
        <table class="table table-borderless table-sm mb-0">
          <tr><td class="text-muted">العميل</td><td><strong><?= htmlspecialchars($contract['client_name']) ?></strong></td></tr>
          <tr><td class="text-muted">البداية</td><td><?= $contract['start_date'] ?></td></tr>
          <tr><td class="text-muted">الانتهاء</td><td><?= $contract['end_date'] ?></td></tr>
          <tr><td class="text-muted">المدة الكلية</td><td><?= $days_total ?> يوم</td></tr>
          <tr><td class="text-muted">الأيام المتبقية</td><td class="text-warning fw-bold"><?= $remain_days ?> يوم</td></tr>
          <tr><td class="text-muted">إجمالي العقد</td><td class="fw-bold"><?= number_format($contract['total'], 2) ?> ر.س</td></tr>
        </table>
      </div>
    </div>

    <div class="card mt-3">
      <div class="card-header fw-bold"><i class="bi bi-lightbulb me-1"></i> ملاحظة</div>
      <div class="card-body">
        <p class="small text-muted mb-0">
          سيتم احتساب سعر المعدات الجديدة بضرب الكمية × السعر اليومي × <strong><?= $remain_days ?> يوم</strong>، وسيُضاف المبلغ الناتج لإجمالي العقد والفاتورة.
        </p>
      </div>
    </div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/tom-select@2.3.1/dist/js/tom-select.complete.min.js"></script>
<script>
const equipData = <?= json_encode(array_column($equip_list, null, 'id')) ?>;
const remainDays = <?= $remain_days ?>;

const equipOptions = [{value:'', text:'-- اختر المعدة --'}].concat(
    Object.values(equipData).map(e => ({value: String(e.id), text: e.name, price: e.price_day}))
);

function initEquipSelect(el) {
    return new TomSelect(el, {
        options: equipOptions,
        items: [el.value || ''],
        valueField: 'value',
        labelField: 'text',
        searchField: 'text',
        placeholder: '-- اختر المعدة --',
        allowEmptyOption: true,
        create: false,
        onChange: function(value) {
            const row = el.closest('tr');
            const priceInput = row.querySelector('.item-price');
            priceInput.value = (value && equipData[value]) ? equipData[value].price_day : '';
            calcRow(priceInput);
        }
    });
}

document.querySelectorAll('.equip-select').forEach(el => initEquipSelect(el));

function calcRow(input) {
    const row = input.closest('tr');
    const qty   = parseFloat(row.querySelector('.item-qty').value) || 0;
    const price = parseFloat(row.querySelector('.item-price').value) || 0;
    row.querySelector('.row-total').value = (qty * price * remainDays).toFixed(2);
    calcTotal();
}

function calcTotal() {
    let total = 0;
    document.querySelectorAll('.row-total').forEach(el => total += parseFloat(el.value) || 0);
    document.getElementById('grandTotal').value = total.toFixed(2);
}

function addRow() {
    const tbody = document.getElementById('itemsBody');
    const tr = document.createElement('tr');
    tr.className = 'item-row';
    tr.innerHTML = `
        <td><select name="equipment_id[]" class="equip-select"></select></td>
        <td><input type="number" name="item_qty[]" class="form-control item-qty" value="1" min="1" onchange="calcRow(this)"></td>
        <td><input type="number" name="item_price[]" class="form-control item-price" step="0.01" min="0" onchange="calcRow(this)"></td>
        <td><input type="text" class="form-control row-total bg-light" readonly value="0.00"></td>
        <td><button type="button" class="btn btn-sm btn-outline-danger" onclick="removeRow(this)"><i class="bi bi-trash"></i></button></td>`;
    tbody.appendChild(tr);
    initEquipSelect(tr.querySelector('.equip-select'));
}

function removeRow(btn) {
    if (document.querySelectorAll('#itemsBody .item-row').length > 1) {
        btn.closest('tr').remove();
        calcTotal();
    }
}
</script>

<?php include '../../templates/footer.php'; ?>
