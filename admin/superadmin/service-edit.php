<?php
require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$id = (int) ($_GET['id'] ?? 0);

$sv = $db->prepare("SELECT * FROM services WHERE id=?");
$sv->execute([$id]);
$service = $sv->fetch(PDO::FETCH_ASSOC);
if (!$service)
    exit;

$categories = $db->query("SELECT * FROM service_categories")->fetchAll();
$states = $db->query("SELECT * FROM states")->fetchAll();
$facilities = $db->query("SELECT * FROM facilities ORDER BY name")->fetchAll();

$assigned = $db->prepare("SELECT facility_id FROM service_facilities WHERE service_id=?");
$assigned->execute([$id]);
$assignedFacilities = array_column($assigned->fetchAll(), 'facility_id');
?>

<form id="serviceEditForm">

    <input type="hidden" name="id" value="<?= $service['id'] ?>">

    <div class="modal-header">
        <h5 class="modal-title fw-bold">Edit Service</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>

    <div class="modal-body">

        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <button type="button" class="nav-link active" data-bs-toggle="tab" data-bs-target="#details">
                    Details
                </button>
            </li>

            <li class="nav-item">
                <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#facilities">
                    Facilities
                </button>
            </li>

            <li class="nav-item">
                <button type="button" class="nav-link" data-bs-toggle="tab" data-bs-target="#images">
                    Images
                </button>
            </li>
        </ul>

        <div class="tab-content">

            <!-- DETAILS -->
            <div class="tab-pane fade show active" id="details">
                <div class="row g-3">
                    <div class="col-md-6">
                        <label class="fw-semibold">Business Name</label>
                        <input name="business_name" class="form-control"
                            value="<?= htmlspecialchars($service['business_name']) ?>" required>
                    </div>

                    <div class="col-md-6">
                        <label class="fw-semibold">Category</label>
                        <select name="category_id" class="form-select">
                            <?php foreach ($categories as $c): ?>
                                <option value="<?= $c['id'] ?>" <?= $service['category_id'] == $c['id'] ? 'selected' : '' ?>>
                                    <?= $c['name'] ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-6">
                        <label class="fw-semibold">Registration Fee</label>
                        <input type="number" name="registration_fee" class="form-control"
                            value="<?= $service['registration_fee'] ?>">
                    </div>

                    <div class="col-md-6">
                        <label class="fw-semibold">Status</label>
                        <select name="status" class="form-select">
                            <?php foreach (['pending', 'approved', 'suspended', 'rejected'] as $st): ?>
                                <option value="<?= $st ?>" <?= $service['status'] == $st ? 'selected' : '' ?>>
                                    <?= ucfirst($st) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>

            <!-- FACILITIES -->
            <div class="tab-pane fade" id="facilities">
                <div class="row">
                    <?php foreach ($facilities as $f): ?>
                        <div class="col-md-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" name="facilities[]" value="<?= $f['id'] ?>"
                                    <?= in_array($f['id'], $assignedFacilities) ? 'checked' : '' ?>>
                                <label class="form-check-label"><?= $f['name'] ?></label>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <!-- IMAGES -->
            <div class="tab-pane fade" id="images">
                <label class="fw-semibold">Upload Images</label>
                <input type="file" class="form-control" multiple
                    onchange="uploadServiceImages(this, <?= $service['id'] ?>)">
                <div id="uploadStatus" class="text-muted mt-2"></div>
            </div>

        </div>
    </div>

    <div class="modal-footer">
        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary" type="submit">
            <i class="bi bi-save"></i> Save Changes
        </button>
    </div>

</form>

<script>
    function uploadServiceImages(input, serviceId) {
        const data = new FormData();
        for (let file of input.files) {
            data.append('images[]', file);
        }
        data.append('service_id', serviceId);

        fetch('service-images-upload.php', { method: 'POST', body: data })
            .then(res => res.json())
            .then(d => document.getElementById('uploadStatus').innerText = d.message);
    }
</script>