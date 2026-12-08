<?php
/**
 * DisNaija – Facility profile (all registered information on one screen).
 *
 * facility_profile_load()   gathers every piece of data captured for a facility.
 * facility_profile_render() renders it as a Bootstrap 5 fragment that works inside
 *                           a modal or on the stand-alone page admin/facility-profile.php.
 */

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/visibility.php';
require_once __DIR__ . '/certificate.php';

/** Runs a query and returns all rows, or [] if the table/column does not exist. */
function facility_profile_rows(PDO $db, string $sql, array $params): array
{
    try {
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('[facility-profile] ' . $e->getMessage());
        return [];
    }
}

function facility_profile_load(PDO $db, int $serviceId): ?array
{
    $stmt = $db->prepare("
        SELECT
            s.*,
            st.name AS state_name,
            l.name  AS lga_name,
            c.name  AS category_name,
            o.full_name AS owner_name, o.email AS owner_email, o.phone AS owner_phone,
            o.username  AS owner_username, o.status AS owner_status,
            a.full_name AS agent_name, a.email AS agent_email, a.phone AS agent_phone
        FROM services s
        LEFT JOIN states st            ON st.id = s.state_id
        LEFT JOIN lgas l               ON l.id = s.lga_id
        LEFT JOIN service_categories c ON c.id = s.category_id
        LEFT JOIN users o              ON o.id = s.owner_id
        LEFT JOIN users a              ON a.id = s.agent_id
        WHERE s.id = ?
        LIMIT 1
    ");
    $stmt->execute([$serviceId]);
    $service = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$service) {
        return null;
    }

    $images = facility_profile_rows($db, "
        SELECT image_path FROM service_images WHERE service_id = ? ORDER BY sort_order ASC, id ASC
    ", [$serviceId]);

    $facilities = facility_profile_rows($db, "
        SELECT f.name FROM service_facilities sf
        JOIN facilities f ON f.id = sf.facility_id
        WHERE sf.service_id = ?
        ORDER BY f.name
    ", [$serviceId]);

    $rooms = facility_profile_rows($db, "
        SELECT id, room_name, price, max_guests, total_rooms, status, description
        FROM service_room_categories
        WHERE service_id = ?
        ORDER BY price ASC, id ASC
    ", [$serviceId]);

    // Values captured by agents in the mobile app (service_dynamic_values)…
    $dynamic = facility_profile_rows($db, "
        SELECT COALESCE(f.field_label, v.field_key) AS label, v.field_value AS value
        FROM service_dynamic_values v
        LEFT JOIN service_form_fields f ON f.id = v.field_id
        WHERE v.service_id = ?
        ORDER BY f.sort_order ASC, v.id ASC
    ", [$serviceId]);

    // …and values captured on the web (service_dynamic_answers)
    $dynamicWeb = facility_profile_rows($db, "
        SELECT f.field_label AS label,
               COALESCE(o.option_label, a.answer_text, a.answer_value) AS value
        FROM service_dynamic_answers a
        JOIN service_form_fields f ON f.id = a.field_id
        LEFT JOIN service_form_field_options o ON o.id = a.option_id
        WHERE a.service_id = ?
        ORDER BY f.sort_order ASC
    ", [$serviceId]);

    $seen = [];
    $fields = [];
    foreach (array_merge($dynamic, $dynamicWeb) as $row) {
        $label = trim((string) $row['label']);
        $value = trim((string) $row['value']);
        if ($label === '' || $value === '' || isset($seen[strtolower($label)])) {
            continue;
        }
        $seen[strtolower($label)] = true;
        $fields[] = ['label' => ucwords(str_replace('_', ' ', $label)), 'value' => $value];
    }

    $answers = facility_profile_rows($db, "
        SELECT COUNT(DISTINCT question_id) AS answered, ROUND(AVG(score), 1) AS avg_score
        FROM rating_questionnaire_answers WHERE service_id = ?
    ", [$serviceId]);

    return [
        'service' => $service,
        'images' => array_values(array_filter(array_map(fn($r) => public_asset_path($r['image_path']), $images))),
        'facilities' => array_column($facilities, 'name'),
        'rooms' => $rooms,
        'fields' => $fields,
        'questionnaire' => $answers[0] ?? ['answered' => 0, 'avg_score' => null],
    ];
}

function facility_profile_render(array $data, array $session): string
{
    $s = $data['service'];
    $e = fn($v) => htmlspecialchars((string) ($v ?? ''), ENT_QUOTES, 'UTF-8');
    $orDash = fn($v) => (isset($v) && trim((string) $v) !== '') ? $e($v) : '<span class="text-muted">—</span>';
    $money = fn($v) => '₦' . number_format((float) $v, 2);
    $date = fn($v) => $v ? $e(date('d M Y', strtotime($v))) : '<span class="text-muted">—</span>';

    $statusColors = ['approved' => 'success', 'onboarded' => 'success', 'pending' => 'warning', 'submitted' => 'info', 'rejected' => 'danger', 'suspended' => 'secondary'];
    $paymentColors = ['paid' => 'success', 'pending' => 'warning', 'due' => 'warning', 'overdue' => 'danger', 'rejected' => 'danger'];

    $lat = is_numeric($s['latitude'] ?? null) ? (float) $s['latitude'] : null;
    $lng = is_numeric($s['longitude'] ?? null) ? (float) $s['longitude'] : null;
    $hasCoords = $lat !== null && $lng !== null && !($lat == 0.0 && $lng == 0.0);

    $fullAddress = implode(', ', array_filter([
        trim((string) ($s['address'] ?? '')),
        $s['lga_name'] ?? '',
        ($s['state_name'] ?? '') ? $s['state_name'] . ' State' : '',
    ]));

    [$certEligible, $certReason] = certificate_eligibility($s);
    $role = (int) ($session['role'] ?? 0);
    $isAdmin = in_array($role, [ROLE_SUPERADMIN, ROLE_STATEADMIN], true);
    $isPublic = in_array($s['status'], PUBLIC_SERVICE_STATUSES, true) && (int) ($s['is_public'] ?? 1) === 1;

    ob_start();
    ?>
    <div class="facility-profile">
        <style>
            .facility-profile .fp-label{font-size:.75rem;text-transform:uppercase;letter-spacing:.04em;color:#6c757d;margin-bottom:2px}
            .facility-profile .fp-value{font-weight:600;word-break:break-word}
            .facility-profile .fp-card{border:1px solid #eef0f3;border-radius:12px;padding:16px;height:100%;background:#fff}
            .facility-profile .fp-gallery img{width:120px;height:90px;object-fit:cover;border-radius:8px;margin:0 8px 8px 0}
            .facility-profile .fp-map{width:100%;height:260px;border:0;border-radius:12px}
        </style>

        <!-- HEADER -->
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
            <div class="d-flex align-items-center gap-3">
                <?php if (!empty($s['company_logo'])): ?>
                    <img src="<?= $e(public_asset_path($s['company_logo'])) ?>" alt="" style="width:64px;height:64px;object-fit:cover;border-radius:12px">
                <?php endif; ?>
                <div>
                    <h4 class="fw-bold mb-1"><?= $e($s['business_name']) ?></h4>
                    <div class="text-muted small">
                        ID: BUS<?= (int) $s['id'] ?>
                        <?php if (!empty($s['invoice_number'])): ?> · Ref: <?= $e($s['invoice_number']) ?><?php endif; ?>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <span class="badge bg-<?= $statusColors[$s['status']] ?? 'secondary' ?> fs-6"><?= $e(ucfirst((string) $s['status'])) ?></span>
                <span class="badge bg-<?= $paymentColors[$s['payment_status']] ?? 'secondary' ?> fs-6">Payment: <?= $e(ucfirst((string) ($s['payment_status'] ?: 'n/a'))) ?></span>
                <span class="badge bg-<?= $isPublic ? 'primary' : 'light text-dark border' ?> fs-6"><?= $isPublic ? 'Visible to end users' : 'Not listed publicly' ?></span>
            </div>
        </div>

        <!-- LOCATION + CONTACT -->
        <div class="row g-3 mb-3">
            <div class="col-lg-6">
                <div class="fp-card">
                    <h6 class="fw-bold mb-3"><i class="bi bi-geo-alt me-1"></i> Location</h6>
                    <div class="mb-3">
                        <div class="fp-label">Facility address</div>
                        <div class="fp-value"><?= $orDash($s['address'] ?? null) ?></div>
                    </div>
                    <div class="row g-3">
                        <div class="col-6"><div class="fp-label">State</div><div class="fp-value"><?= $orDash($s['state_name'] ?? null) ?></div></div>
                        <div class="col-6"><div class="fp-label">LGA</div><div class="fp-value"><?= $orDash($s['lga_name'] ?? null) ?></div></div>
                        <div class="col-12">
                            <div class="fp-label">GPS coordinates</div>
                            <div class="fp-value">
                                <?php if ($hasCoords): ?>
                                    <?= $e(number_format($lat, 6)) ?>, <?= $e(number_format($lng, 6)) ?>
                                    <a class="ms-2 small" target="_blank" rel="noopener" href="https://www.google.com/maps/search/?api=1&query=<?= $lat ?>,<?= $lng ?>">Open in Google Maps <i class="bi bi-box-arrow-up-right"></i></a>
                                <?php else: ?>
                                    <span class="text-muted">Not captured</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-lg-6">
                <div class="fp-card">
                    <h6 class="fw-bold mb-3"><i class="bi bi-person-badge me-1"></i> Facility Operator &amp; Agent</h6>
                    <div class="row g-3">
                        <div class="col-6"><div class="fp-label">Operator / Owner</div><div class="fp-value"><?= $orDash($s['owner_name'] ?? null) ?></div></div>
                        <div class="col-6"><div class="fp-label">Username</div><div class="fp-value"><?= $orDash($s['owner_username'] ?? null) ?></div></div>
                        <div class="col-6"><div class="fp-label">Email</div><div class="fp-value"><?= !empty($s['owner_email']) ? '<a href="mailto:' . $e($s['owner_email']) . '">' . $e($s['owner_email']) . '</a>' : $orDash(null) ?></div></div>
                        <div class="col-6"><div class="fp-label">Phone</div><div class="fp-value"><?= !empty($s['owner_phone']) ? '<a href="tel:' . $e($s['owner_phone']) . '">' . $e($s['owner_phone']) . '</a>' : $orDash(null) ?></div></div>
                        <div class="col-6"><div class="fp-label">Registered by (agent)</div><div class="fp-value"><?= $orDash($s['agent_name'] ?? null) ?></div></div>
                        <div class="col-6"><div class="fp-label">Agent contact</div><div class="fp-value"><?= $orDash(trim(($s['agent_phone'] ?? '') . ' ' . ($s['agent_email'] ?? ''))) ?></div></div>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($hasCoords): ?>
            <div class="mb-3">
                <iframe class="fp-map" loading="lazy" referrerpolicy="no-referrer-when-downgrade"
                    src="https://maps.google.com/maps?q=<?= $lat ?>,<?= $lng ?>&z=16&output=embed"></iframe>
            </div>
        <?php endif; ?>

        <!-- BUSINESS -->
        <div class="fp-card mb-3">
            <h6 class="fw-bold mb-3"><i class="bi bi-building me-1"></i> Business information</h6>
            <div class="row g-3">
                <div class="col-md-3 col-6"><div class="fp-label">Category</div><div class="fp-value"><?= $orDash($s['category_name'] ?? null) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Rating</div><div class="fp-value"><?= number_format((float) ($s['rating'] ?? 0), 1) ?> ★ <small class="text-muted">(<?= $e($s['rating_source'] ?? 'auto') ?>)</small></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Number of rooms</div><div class="fp-value"><?= $orDash($s['number_of_rooms'] ?? null) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Number of floors</div><div class="fp-value"><?= $orDash($s['number_of_floors'] ?? null) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Registration fee</div><div class="fp-value"><?= $money($s['registration_fee'] ?? 0) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Next payment</div><div class="fp-value"><?= $date($s['next_payment_date'] ?? null) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Registered on</div><div class="fp-value"><?= $date($s['created_at'] ?? null) ?></div></div>
                <div class="col-md-3 col-6"><div class="fp-label">Questionnaire</div><div class="fp-value"><?= (int) ($data['questionnaire']['answered'] ?? 0) ?> answers<?= !empty($s['questionnaire_completed']) ? ' · completed' : '' ?></div></div>
                <div class="col-12"><div class="fp-label">Description</div><div class="fp-value fw-normal"><?= nl2br($orDash($s['description'] ?? null)) ?></div></div>
                <?php if ($data['facilities']): ?>
                    <div class="col-12">
                        <div class="fp-label">Facilities</div>
                        <div><?php foreach ($data['facilities'] as $f): ?><span class="badge bg-light text-dark border me-1 mb-1"><?= $e($f) ?></span><?php endforeach; ?></div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- DYNAMIC FIELDS -->
        <?php if ($data['fields']): ?>
            <div class="fp-card mb-3">
                <h6 class="fw-bold mb-3"><i class="bi bi-ui-checks me-1"></i> Additional registered details</h6>
                <div class="row g-3">
                    <?php foreach ($data['fields'] as $field): ?>
                        <div class="col-md-4 col-6"><div class="fp-label"><?= $e($field['label']) ?></div><div class="fp-value"><?= $e($field['value']) ?></div></div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- ROOMS -->
        <div class="fp-card mb-3">
            <h6 class="fw-bold mb-3"><i class="bi bi-door-open me-1"></i> Room types &amp; rates</h6>
            <?php if ($data['rooms']): ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead><tr><th>Room type</th><th class="text-end">Rate / night</th><th class="text-center">Max guests</th><th class="text-center">Units</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($data['rooms'] as $room):
                                $active = in_array((string) $room['status'], ['1', 'active'], true); ?>
                                <tr>
                                    <td><?= $e($room['room_name']) ?></td>
                                    <td class="text-end"><?= $money($room['price']) ?></td>
                                    <td class="text-center"><?= (int) $room['max_guests'] ?></td>
                                    <td class="text-center"><?= (int) $room['total_rooms'] ?></td>
                                    <td><span class="badge bg-<?= $active ? 'success' : 'secondary' ?>"><?= $active ? 'Active' : 'Inactive' ?></span></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0">No room types have been added yet. The business owner can add rooms from their dashboard.</p>
            <?php endif; ?>
        </div>

        <!-- GALLERY -->
        <?php if ($data['images']): ?>
            <div class="fp-card mb-3">
                <h6 class="fw-bold mb-3"><i class="bi bi-images me-1"></i> Images</h6>
                <div class="fp-gallery d-flex flex-wrap">
                    <?php foreach ($data['images'] as $img): ?>
                        <a href="<?= $e($img) ?>" target="_blank" rel="noopener"><img src="<?= $e($img) ?>" alt=""></a>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <!-- CERTIFICATE -->
        <div class="fp-card">
            <h6 class="fw-bold mb-3"><i class="bi bi-award me-1"></i> Certificate</h6>
            <?php if ($certEligible): ?>
                <div class="d-flex flex-wrap gap-2 align-items-center">
                    <a class="btn btn-sm btn-primary" href="/admin/certificate.php?action=download&service_id=<?= (int) $s['id'] ?>">
                        <i class="bi bi-download me-1"></i> Download certificate
                    </a>
                    <?php if ($isAdmin): ?>
                        <button type="button" class="btn btn-sm btn-outline-success cert-send-btn" data-id="<?= (int) $s['id'] ?>" data-name="<?= $e($s['business_name']) ?>">
                            <i class="bi bi-send me-1"></i> Send certificate
                        </button>
                    <?php endif; ?>
                    <?php if (!empty($s['certificate_issued_at'])): ?>
                        <span class="text-muted small">First issued <?= $date($s['certificate_issued_at']) ?></span>
                    <?php endif; ?>
                </div>
            <?php else: ?>
                <p class="text-muted mb-0"><?= $e($certReason) ?></p>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
}
