<?php

$page_title = "Dynamic Fields Builder";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);

require_once "../../config/db.php";

$categoryId = (int)($_GET['category_id'] ?? 1);

$search = trim($_GET['search'] ?? '');

$page = max(1, (int)($_GET['page'] ?? 1));

$limit = 10;

$offset = ($page - 1) * $limit;

/* =========================================================
ADD FIELD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'add_field') {

    $stmt = $db->prepare("
        INSERT INTO service_form_fields
        (
            category_id,
            field_label,
            field_key,
            field_type,
            is_required,
            placeholder,
            sort_order,
            status,
            created_at
        )
        VALUES(?,?,?,?,?,?,?,1,NOW())
    ");

    $stmt->execute([
        $_POST['category_id'],
        $_POST['field_label'],
        $_POST['field_key'],
        $_POST['field_type'],
        $_POST['is_required'],
        $_POST['placeholder'],
        $_POST['sort_order']
    ]);

    $fieldId = $db->lastInsertId();

    /* OPTIONS */

    if ($_POST['field_type'] === 'dropdown') {

        if (!empty($_POST['option_label'])) {

            foreach ($_POST['option_label'] as $index => $label) {

                if (trim($label) === '') {
                    continue;
                }

                $value = $_POST['option_value'][$index] ?? '';

                $stmt = $db->prepare("
                    INSERT INTO service_form_field_options
                    (
                        field_id,
                        option_label,
                        option_value,
                        sort_order,
                        status
                    )
                    VALUES(?,?,?,?,1)
                ");

                $stmt->execute([
                    $fieldId,
                    $label,
                    $value,
                    $index + 1
                ]);
            }
        }
    }

    echo json_encode([
        'success' => true
    ]);

    exit;
}

/* =========================================================
EDIT FIELD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'edit_field') {

    $stmt = $db->prepare("
        UPDATE service_form_fields
        SET
            field_label=?,
            field_key=?,
            field_type=?,
            is_required=?,
            placeholder=?,
            sort_order=?
        WHERE id=?
    ");

    $stmt->execute([
        $_POST['field_label'],
        $_POST['field_key'],
        $_POST['field_type'],
        $_POST['is_required'],
        $_POST['placeholder'],
        $_POST['sort_order'],
        $_POST['id']
    ]);

    echo json_encode([
        'success' => true
    ]);

    exit;
}

/* =========================================================
DELETE FIELD
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'delete_field') {

    $fieldId = $_POST['id'];

    try {

        $db->beginTransaction();

        $stmt = $db->prepare("
            DELETE FROM service_form_field_options
            WHERE field_id=?
        ");

        $stmt->execute([$fieldId]);

        $stmt = $db->prepare("
            DELETE FROM service_form_fields
            WHERE id=?
        ");

        $stmt->execute([$fieldId]);

        $db->commit();

        echo json_encode([
            'success' => true
        ]);

    } catch (Exception $e) {

        $db->rollBack();

        echo json_encode([
            'success' => false
        ]);
    }

    exit;
}

/* =========================================================
ADD OPTION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'add_option') {

    $stmt = $db->prepare("
        INSERT INTO service_form_field_options
        (
            field_id,
            option_label,
            option_value,
            sort_order,
            status
        )
        VALUES(?,?,?,?,1)
    ");

    $stmt->execute([
        $_POST['field_id'],
        $_POST['option_label'],
        $_POST['option_value'],
        $_POST['sort_order']
    ]);

    echo json_encode([
        'success' => true
    ]);

    exit;
}

/* =========================================================
DELETE OPTION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'delete_option') {

    $stmt = $db->prepare("
        DELETE FROM service_form_field_options
        WHERE id=?
    ");

    $stmt->execute([$_POST['id']]);

    echo json_encode([
        'success' => true
    ]);

    exit;
}

/* =========================================================
EDIT OPTION
========================================================= */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'edit_option') {

    $stmt = $db->prepare("
        UPDATE service_form_field_options
        SET
            option_label=?,
            option_value=?
        WHERE id=?
    ");

    $stmt->execute([
        $_POST['option_label'],
        $_POST['option_value'],
        $_POST['id']
    ]);

    echo json_encode([
        'success' => true
    ]);

    exit;
}

/* =========================================================
LOAD CATEGORIES
========================================================= */

$categories = $db->query("
    SELECT *
    FROM service_categories
    WHERE status=1
    ORDER BY name ASC
")->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
TOTAL COUNT
========================================================= */

$countSql = "
SELECT COUNT(*)
FROM service_form_fields
WHERE category_id=?
AND status=1
";

$countParams = [$categoryId];

if ($search !== '') {

    $countSql .= "
    AND (
        field_label LIKE ?
        OR field_key LIKE ?
    )
    ";

    $countParams[] = "%$search%";
    $countParams[] = "%$search%";
}

$stmt = $db->prepare($countSql);

$stmt->execute($countParams);

$totalRows = $stmt->fetchColumn();

$totalPages = ceil($totalRows / $limit);

/* =========================================================
LOAD FIELDS
========================================================= */

$sql = "
SELECT *
FROM service_form_fields
WHERE category_id=?
AND status=1
";

$params = [$categoryId];

if ($search !== '') {

    $sql .= "
    AND (
        field_label LIKE ?
        OR field_key LIKE ?
    )
    ";

    $params[] = "%$search%";
    $params[] = "%$search%";
}

$sql .= "
ORDER BY sort_order ASC
LIMIT $limit OFFSET $offset
";

$stmt = $db->prepare($sql);

$stmt->execute($params);

$fields = $stmt->fetchAll(PDO::FETCH_ASSOC);

$optionsMap = [];

$fieldIds = array_column($fields, 'id');

if (!empty($fieldIds)) {

    $placeholders = implode(',', array_fill(0, count($fieldIds), '?'));

    $stmt = $db->prepare("
        SELECT *
        FROM service_form_field_options
        WHERE field_id IN ($placeholders)
        AND status=1
        ORDER BY sort_order ASC
    ");

    $stmt->execute($fieldIds);

    $options = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($options as $opt) {

        $optionsMap[$opt['field_id']][] = $opt;
    }
}

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

?>

<main class="app-main">

<div class="app-content-header">

<div class="container-fluid">

<div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

<div>

<h3 class="mb-1">
Dynamic Fields Builder
</h3>

<p class="text-muted mb-0">
Manage all dynamic fields for service categories
</p>

</div>

<div>

<form method="GET" class="d-flex gap-2">

<input
    type="hidden"
    name="category_id"
    value="<?= $categoryId ?>"
>

<input
    type="text"
    name="search"
    value="<?= htmlspecialchars($search) ?>"
    class="form-control"
    placeholder="Search fields..."
>

<select
    name="category_id"
    class="form-select"
    onchange="this.form.submit()"
>

<?php foreach ($categories as $cat): ?>

<option
    value="<?= $cat['id'] ?>"
    <?= $categoryId == $cat['id'] ? 'selected' : '' ?>
>
<?= htmlspecialchars($cat['name']) ?>
</option>

<?php endforeach; ?>

</select>

<button class="btn btn-primary">
Search
</button>

</form>

</div>

</div>

</div>

</div>

<div class="container-fluid">

<div class="row">

<!-- =========================================================
LEFT
========================================================= -->

<div class="col-lg-4">

<div class="card shadow-sm border-0">

<div class="card-header bg-primary text-white">

<h5 class="mb-0">
Add New Field
</h5>

</div>

<div class="card-body">

<form id="fieldForm">

<input type="hidden" name="ajax" value="add_field">

<input
    type="hidden"
    name="category_id"
    value="<?= $categoryId ?>"
>

<div class="mb-3">

<label class="fw-semibold">
Field Label
</label>

<input
    type="text"
    name="field_label"
    class="form-control"
    required
>

</div>

<div class="mb-3">

<label class="fw-semibold">
Field Key
</label>

<input
    type="text"
    name="field_key"
    class="form-control"
    required
>

<div class="small text-muted mt-1">
Example: number_of_rooms
</div>

</div>

<div class="mb-3">

<label class="fw-semibold">
Field Type
</label>

<select
    name="field_type"
    id="fieldType"
    class="form-select"
    onchange="toggleOptions()"
>

<option value="text">Text</option>
<option value="number">Number</option>
<option value="textarea">Textarea</option>
<option value="dropdown">Dropdown</option>
<option value="yes_no">Yes / No</option>

</select>

</div>

<div class="mb-3">

<label class="fw-semibold">
Placeholder
</label>

<input
    type="text"
    name="placeholder"
    class="form-control"
>

</div>

<div class="row">

<div class="col-md-6 mb-3">

<label class="fw-semibold">
Required
</label>

<select
    name="is_required"
    class="form-select"
>

<option value="1">Yes</option>
<option value="0">No</option>

</select>

</div>

<div class="col-md-6 mb-3">

<label class="fw-semibold">
Sort Order
</label>

<input
    type="number"
    name="sort_order"
    value="1"
    class="form-control"
>

</div>

</div>

<div
    id="optionContainer"
    style="display:none;"
>

<hr>

<div class="d-flex justify-content-between align-items-center mb-3">

<h6 class="mb-0">
Dropdown Options
</h6>

<button
    type="button"
    class="btn btn-sm btn-outline-primary"
    onclick="addOption()"
>
<i class="fa fa-plus"></i>
Add
</button>

</div>

<div id="optionsWrap">

<div class="row option-row mb-2">

<div class="col">

<input
    type="text"
    name="option_label[]"
    class="form-control"
    placeholder="Option Label"
>

</div>

<div class="col">

<input
    type="text"
    name="option_value[]"
    class="form-control"
    placeholder="Option Value"
>

</div>

<div class="col-auto">

<button
    type="button"
    class="btn btn-danger"
    onclick="removeOption(this)"
>
×
</button>

</div>

</div>

</div>

</div>

<hr>

<button
    type="button"
    class="btn btn-success w-100"
    onclick="saveField()"
>
Save Field
</button>

</form>

</div>

</div>

</div>

<!-- =========================================================
RIGHT
========================================================= -->

<div class="col-lg-8">

<div class="card shadow-sm border-0">

<div class="card-header d-flex justify-content-between align-items-center">

<div>

<h5 class="mb-0">
Fields List
</h5>

</div>

<span class="badge bg-primary">
<?= $totalRows ?> Fields
</span>

</div>

<div class="card-body">

<?php if (empty($fields)): ?>

<div class="text-center py-5">

<h5 class="text-muted">
No fields found
</h5>

</div>

<?php endif; ?>

<?php foreach ($fields as $field): ?>

<div class="card border mb-3 shadow-sm">

<div class="card-body">

<div class="d-flex justify-content-between align-items-start">

<div>

<h5 class="mb-1">
<?= htmlspecialchars($field['field_label']) ?>
</h5>

<div class="text-muted small mb-2">
<?= htmlspecialchars($field['field_key']) ?>
</div>

<div class="d-flex flex-wrap gap-2">

<span class="badge bg-primary">
<?= htmlspecialchars($field['field_type']) ?>
</span>

<?php if ($field['is_required']): ?>

<span class="badge bg-danger">
Required
</span>

<?php endif; ?>

<span class="badge bg-secondary">
Sort: <?= $field['sort_order'] ?>
</span>

</div>

</div>

<div class="btn-group">

<button
    class="btn btn-outline-primary btn-sm"
    onclick="openEditModal(
        '<?= $field['id'] ?>',
        '<?= htmlspecialchars($field['field_label'], ENT_QUOTES) ?>',
        '<?= htmlspecialchars($field['field_key'], ENT_QUOTES) ?>',
        '<?= htmlspecialchars($field['field_type'], ENT_QUOTES) ?>',
        '<?= htmlspecialchars($field['placeholder'], ENT_QUOTES) ?>',
        '<?= $field['is_required'] ?>',
        '<?= $field['sort_order'] ?>'
    )"
>
<i class="fa fa-pen"></i>
</button>

<button
    class="btn btn-outline-danger btn-sm"
    onclick="deleteField(<?= $field['id'] ?>)"
>
<i class="fa fa-trash"></i>
</button>

</div>

</div>

<?php if (!empty($optionsMap[$field['id']])): ?>

<hr>

<div class="d-flex flex-wrap gap-2 mb-3">

<?php foreach ($optionsMap[$field['id']] as $opt): ?>

<div class="badge bg-light text-dark border p-2">

<?= htmlspecialchars($opt['option_label']) ?>

<button
    class="btn btn-sm text-danger p-0 ms-2"
    onclick="deleteOption(<?= $opt['id'] ?>)"
>
<i class="fa fa-times"></i>
</button>

</div>

<?php endforeach; ?>

</div>

<div class="input-group input-group-sm">

<input
    type="text"
    class="form-control"
    placeholder="Option Label"
    id="label_<?= $field['id'] ?>"
>

<input
    type="text"
    class="form-control"
    placeholder="Option Value"
    id="value_<?= $field['id'] ?>"
>

<button
    class="btn btn-success"
    onclick="addFieldOption(<?= $field['id'] ?>)"
>
Add
</button>

</div>

<?php endif; ?>

</div>

</div>

<?php endforeach; ?>

<!-- PAGINATION -->

<?php if ($totalPages > 1): ?>

<nav class="mt-4">

<ul class="pagination justify-content-center">

<li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

<a
    class="page-link"
    href="?category_id=<?= $categoryId ?>&search=<?= urlencode($search) ?>&page=<?= $page - 1 ?>"
>
Previous
</a>

</li>

<?php for ($i = 1; $i <= $totalPages; $i++): ?>

<li class="page-item <?= $i == $page ? 'active' : '' ?>">

<a
    class="page-link"
    href="?category_id=<?= $categoryId ?>&search=<?= urlencode($search) ?>&page=<?= $i ?>"
>
<?= $i ?>
</a>

</li>

<?php endfor; ?>

<li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

<a
    class="page-link"
    href="?category_id=<?= $categoryId ?>&search=<?= urlencode($search) ?>&page=<?= $page + 1 ?>"
>
Next
</a>

</li>

</ul>

</nav>

<?php endif; ?>

</div>

</div>

</div>

</div>

</div>

</main>

<!-- =========================================================
EDIT MODAL
========================================================= -->

<div class="modal fade" id="editModal">

<div class="modal-dialog">

<div class="modal-content">

<div class="modal-header">

<h5 class="modal-title">
Edit Field
</h5>

<button
    class="btn-close"
    data-bs-dismiss="modal"
></button>

</div>

<div class="modal-body">

<input type="hidden" id="edit_id">

<div class="mb-3">

<label>
Field Label
</label>

<input
    type="text"
    id="edit_label"
    class="form-control"
>

</div>

<div class="mb-3">

<label>
Field Key
</label>

<input
    type="text"
    id="edit_key"
    class="form-control"
>

</div>

<div class="mb-3">

<label>
Field Type
</label>

<select
    id="edit_type"
    class="form-select"
>

<option value="text">Text</option>
<option value="number">Number</option>
<option value="textarea">Textarea</option>
<option value="dropdown">Dropdown</option>
<option value="yes_no">Yes / No</option>

</select>

</div>

<div class="mb-3">

<label>
Placeholder
</label>

<input
    type="text"
    id="edit_placeholder"
    class="form-control"
>

</div>

<div class="row">

<div class="col">

<label>
Required
</label>

<select
    id="edit_required"
    class="form-select"
>

<option value="1">Yes</option>
<option value="0">No</option>

</select>

</div>

<div class="col">

<label>
Sort Order
</label>

<input
    type="number"
    id="edit_sort"
    class="form-control"
>

</div>

</div>

</div>

<div class="modal-footer">

<button
    class="btn btn-secondary"
    data-bs-dismiss="modal"
>
Cancel
</button>

<button
    class="btn btn-primary"
    onclick="updateField()"
>
Save Changes
</button>

</div>

</div>

</div>

</div>

<script>

function toggleOptions() {

    let type = document.getElementById('fieldType').value

    document.getElementById('optionContainer').style.display =
        type === 'dropdown'
        ? 'block'
        : 'none'
}

function addOption() {

    let html = `
    <div class="row option-row mb-2">

        <div class="col">

            <input
                type="text"
                name="option_label[]"
                class="form-control"
                placeholder="Option Label"
            >

        </div>

        <div class="col">

            <input
                type="text"
                name="option_value[]"
                class="form-control"
                placeholder="Option Value"
            >

        </div>

        <div class="col-auto">

            <button
                type="button"
                class="btn btn-danger"
                onclick="removeOption(this)"
            >
            ×
            </button>

        </div>

    </div>
    `

    document
        .getElementById('optionsWrap')
        .insertAdjacentHTML('beforeend', html)
}

function removeOption(btn) {
    btn.closest('.option-row').remove()
}

function saveField() {

    let fd = new FormData(
        document.getElementById('fieldForm')
    )

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {

        if (data.success) {

            alert('Field added successfully')

            location.reload()

        } else {

            alert('Something went wrong')
        }

    })
}

function deleteField(id) {

    if (!confirm('Delete this field?')) {
        return
    }

    let fd = new FormData()

    fd.append('ajax', 'delete_field')
    fd.append('id', id)

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(() => location.reload())
}

function addFieldOption(fieldId) {

    let label = document.getElementById('label_' + fieldId).value
    let value = document.getElementById('value_' + fieldId).value

    if (!label || !value) {
        alert('Please enter label and value')
        return
    }

    let fd = new FormData()

    fd.append('ajax', 'add_option')
    fd.append('field_id', fieldId)
    fd.append('option_label', label)
    fd.append('option_value', value)
    fd.append('sort_order', 1)

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(() => location.reload())
}

function deleteOption(id) {

    if (!confirm('Delete this option?')) {
        return
    }

    let fd = new FormData()

    fd.append('ajax', 'delete_option')
    fd.append('id', id)

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(() => location.reload())
}

function openEditModal(
    id,
    label,
    key,
    type,
    placeholder,
    required,
    sort
) {

    document.getElementById('edit_id').value = id
    document.getElementById('edit_label').value = label
    document.getElementById('edit_key').value = key
    document.getElementById('edit_type').value = type
    document.getElementById('edit_placeholder').value = placeholder
    document.getElementById('edit_required').value = required
    document.getElementById('edit_sort').value = sort

    new bootstrap.Modal(
        document.getElementById('editModal')
    ).show()
}

function updateField() {

    let fd = new FormData()

    fd.append('ajax', 'edit_field')
    fd.append('id', document.getElementById('edit_id').value)
    fd.append('field_label', document.getElementById('edit_label').value)
    fd.append('field_key', document.getElementById('edit_key').value)
    fd.append('field_type', document.getElementById('edit_type').value)
    fd.append('placeholder', document.getElementById('edit_placeholder').value)
    fd.append('is_required', document.getElementById('edit_required').value)
    fd.append('sort_order', document.getElementById('edit_sort').value)

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(r => r.json())
    .then(data => {

        if (data.success) {

            alert('Field updated successfully')

            location.reload()

        } else {

            alert('Something went wrong')
        }

    })
}

</script>

<?php include "../../includes/footer.php"; ?>