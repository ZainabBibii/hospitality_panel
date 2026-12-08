<?php

$page_title = "Questionnaire Builder";

require_once "../../config/auth.php";
requireRole(ROLE_SUPERADMIN);
require_once "../../config/db.php";

$serviceId = isset($_GET['service_id']) ? (int) $_GET['service_id'] : 0;


/* ========================================================
ADD SECTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'add_section') {

    $stmt = $db->prepare("
    INSERT INTO rating_questionnaire_sections
    (service_category_id,title,description,sort_order,status,created_at)
    VALUES(?,?,?,?,1,NOW())
    ");

    $stmt->execute([
        $_POST['service_category_id'],
        $_POST['title'],
        $_POST['description'],
        $_POST['sort_order']
    ]);

    echo json_encode(['success' => true]);
    exit;
}


/* ========================================================
EDIT SECTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'edit_section') {

    $stmt = $db->prepare("
    UPDATE rating_questionnaire_sections
    SET title=?, description=?, sort_order=?
    WHERE id=?
    ");

    $stmt->execute([
        $_POST['title'],
        $_POST['description'],
        $_POST['sort_order'],
        $_POST['id']
    ]);

    echo json_encode(['success' => true]);
    exit;
}


/* ========================================================
DELETE SECTION
======================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'delete_section') {

    $sectionId = $_POST['id'];

    try {

        $db->beginTransaction();

        // 1️⃣ Get all question IDs of this section
        $stmt = $db->prepare("SELECT id FROM rating_questionnaire_questions WHERE section_id=?");
        $stmt->execute([$sectionId]);
        $questionIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

        if (!empty($questionIds)) {

            $placeholders = implode(',', array_fill(0, count($questionIds), '?'));

            // 2️⃣ Delete options of those questions
            $stmt = $db->prepare("DELETE FROM rating_questionnaire_options WHERE question_id IN ($placeholders)");
            $stmt->execute($questionIds);

            // 3️⃣ Delete questions
            $stmt = $db->prepare("DELETE FROM rating_questionnaire_questions WHERE id IN ($placeholders)");
            $stmt->execute($questionIds);
        }

        // 4️⃣ Delete section
        $stmt = $db->prepare("DELETE FROM rating_questionnaire_sections WHERE id=?");
        $stmt->execute([$sectionId]);

        $db->commit();

        echo json_encode(['success' => true]);

    } catch (Exception $e) {

        $db->rollBack();
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }

    exit;
}
/* ========================================================
ADD QUESTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'add_question') {

    $stmt = $db->prepare("
INSERT INTO rating_questionnaire_questions
(section_id,service_category_id,question_text,question_type,max_score,weight,is_required,sort_order,status,created_at)
VALUES(?,?,?,?,?,?,1,?,1,NOW())
");

    $stmt->execute([
        $_POST['section_id'],
        $_POST['service_category_id'],
        $_POST['question_text'],
        $_POST['question_type'],
        $_POST['max_score'],
        $_POST['weight'],
        $_POST['sort_order']
    ]);

    // get the new question id
    $questionId = $db->lastInsertId();


    /* ========================================================
    SAVE OPTIONS FOR THIS QUESTION
    ========================================================= */

    if (!empty($_POST['option_text'])) {

        foreach ($_POST['option_text'] as $index => $text) {

            if (trim($text) === '') {
                continue;
            }

            $score = $_POST['option_score'][$index] ?? 0;

            $stmt = $db->prepare("
        INSERT INTO rating_questionnaire_options
        (question_id, option_text, score, sort_order, status)
        VALUES(?,?,?,?,1)
        ");

            $stmt->execute([
                $questionId,
                $text,
                $score,
                $index + 1
            ]);
        }
    }

    echo json_encode(['success' => true]);
    exit;


}



/* ========================================================
EDIT QUESTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'edit_question') {

    $stmt = $db->prepare("
    UPDATE rating_questionnaire_questions
    SET question_text=?,question_type=?,max_score=?,weight=?,sort_order=?
    WHERE id=?
    ");

    $stmt->execute([
        $_POST['question_text'],
        $_POST['question_type'],
        $_POST['max_score'],
        $_POST['weight'],
        $_POST['sort_order'],
        $_POST['id']
    ]);

    echo json_encode(['success' => true]);
    exit;
}

/* ========================================================
DELETE QUESTION
======================================================== */
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'delete_question') {

    $questionId = $_POST['id'];

    try {

        $db->beginTransaction();

        // 1️⃣ Delete options first
        $stmt = $db->prepare("DELETE FROM rating_questionnaire_options WHERE question_id=?");
        $stmt->execute([$questionId]);

        // 2️⃣ Delete question
        $stmt = $db->prepare("DELETE FROM rating_questionnaire_questions WHERE id=?");
        $stmt->execute([$questionId]);

        $db->commit();

        echo json_encode(['success' => true]);

    } catch (Exception $e) {

        $db->rollBack();
        echo json_encode(['success' => false]);
    }

    exit;
}

/* ========================================================
ADD OPTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'add_option') {

    $stmt = $db->prepare("
    INSERT INTO rating_questionnaire_options
    (question_id,option_text,score,sort_order,status)
    VALUES(?,?,?,?,1)
    ");

    $stmt->execute([
        $_POST['question_id'],
        $_POST['option_text'],
        $_POST['score'],
        $_POST['sort_order']
    ]);

    echo json_encode(['success' => true]);
    exit;
}

/* ========================================================
DELETE OPTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'delete_option') {

    $stmt = $db->prepare("
    UPDATE rating_questionnaire_options
    SET status=0
    WHERE id=?
    ");

    $stmt->execute([$_POST['id']]);

    echo json_encode(['success' => true]);
    exit;
}

/* ========================================================
EDIT OPTION
======================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['ajax'] ?? '') === 'edit_option') {

    $stmt = $db->prepare("
UPDATE rating_questionnaire_options
SET option_text=?,score=?
WHERE id=?
");

    $stmt->execute([
        $_POST['option_text'],
        $_POST['score'],
        $_POST['id']
    ]);

    echo json_encode(['success' => true]);
    exit;

}

/* ========================================================
LOAD DATA
======================================================== */

$services = $db->query("
SELECT id,name
FROM service_categories
WHERE status=1
ORDER BY name
")->fetchAll(PDO::FETCH_ASSOC);

/* ========================================================
SECTIONS
======================================================== */

$stmt = $db->prepare("
SELECT *
FROM rating_questionnaire_sections
WHERE status=1
AND service_category_id=?
ORDER BY sort_order
");

$stmt->execute([$serviceId]);
$sections = $stmt->fetchAll(PDO::FETCH_ASSOC);


$page = isset($_GET['page']) ? (int)$_GET['page'] : 1;
$limit = 5; // questions per page
$offset = ($page - 1) * $limit;

$stmt = $db->prepare("
SELECT COUNT(*) 
FROM rating_questionnaire_questions
WHERE status=1 AND service_category_id=?
");
$stmt->execute([$serviceId]);

$totalQuestions = $stmt->fetchColumn();
$totalPages = ceil($totalQuestions / $limit);

/* ========================================================
QUESTIONS
======================================================== */

$stmt = $db->prepare("
SELECT q.*, s.title AS section_name
FROM rating_questionnaire_questions q
LEFT JOIN rating_questionnaire_sections s
ON s.id = q.section_id
WHERE q.status=1
AND q.service_category_id=?
ORDER BY q.sort_order
LIMIT $limit OFFSET $offset
");

$stmt->execute([$serviceId]);
$questions = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* ========================================================
OPTIONS
======================================================== */

$stmt = $db->prepare("
SELECT *
FROM rating_questionnaire_options
WHERE status=1
AND question_id IN (
SELECT id FROM rating_questionnaire_questions WHERE service_category_id=?
)
");

$stmt->execute([$serviceId]);
$options = $stmt->fetchAll(PDO::FETCH_ASSOC);

include "../../includes/header.php";
include "../../includes/superadmin-sidebar.php";

?>

<style>
    .accordion-collapse {
        display: none;
    }

    .accordion-collapse.show {
        display: block;
    }

    .collapse {
        visibility: visible !important;
    }
</style>

<main class="app-main">

    <!--begin::App Content Header-->
<div class="app-content-header">
    <div class="container-fluid">
        <div class="row">

            <div class="col-sm-6">
                <h3 class="mb-0">Questionnaire Builder</h3>
                <p class="mb-0 opacity-75">
                    Build and manage questionnaire sections and questions
                </p>
            </div>

            <div class="col-sm-6 text-sm-end">
                <?php if ($serviceId): ?>
                    <?php
                    $stmt = $db->prepare("SELECT name FROM service_categories WHERE id=?");
                    $stmt->execute([$serviceId]);
                    $serviceName = $stmt->fetchColumn();
                    ?>
                    <span class="text-muted">
                        Questionnaire for: <strong><?= htmlspecialchars($serviceName) ?></strong>
                    </span>
                <?php endif; ?>
            </div>

        </div>
    </div>
</div>
<!--end::App Content Header-->


    <div class="row">

        <!-- =================================================
SECTIONS
================================================= -->

        <div class="col-md-4">

            <div class="card shadow-sm mb-4">

                <div class="card-header bg-primary text-white">
                    Add Section
                </div>

                <div class="card-body">

                    <form id="sectionForm">

                        <input type="hidden" name="ajax" value="add_section">

                        <input type="hidden" name="service_category_id" value="<?= $serviceId ?>">

                        <div class="mb-3">
                            <label>Section Title</label>
                            <input type="text" name="title" class="form-control" required>
                        </div>

                        <div class="mb-3">
                            <label>Description</label>
                            <textarea name="description" class="form-control"></textarea>
                        </div>

                        <div class="mb-3">
                            <label>Sort Order</label>
                            <input type="number" name="sort_order" value="1" class="form-control">
                        </div>

                        <button type="button" class="btn btn-success w-100" onclick="saveSection()">
                            Add Section
                        </button>

                    </form>

                </div>

            </div>


            <div class="card shadow-sm">

                <div class="card-header">
                    Sections
                </div>

                <div class="card-body">

                    <?php foreach ($sections as $s): ?>

                        <div class="section-card border rounded p-3 mb-2 bg-light">

                            <div class="d-flex justify-content-between align-items-start">

                                <div>

                                    <strong><?= htmlspecialchars($s['title'] ?? '') ?></strong>

                                    <div class="small text-muted">
                                        <?= htmlspecialchars($s['description'] ?? '') ?>
                                    </div>

                                </div>

                                <div class="btn-group">

                                    <button class="btn btn-sm btn-outline-primary" onclick="event.stopPropagation(); openEditSection(
<?= $s['id'] ?>,
'<?= htmlspecialchars($s['title'], ENT_QUOTES) ?>',
'<?= htmlspecialchars($s['description'], ENT_QUOTES) ?>',
<?= $s['sort_order'] ?>
)">
                                        <i class="fa fa-edit"></i>
                                    </button>

                                    <button class="btn btn-sm btn-outline-danger"
                                        onclick="confirmDeleteSection(<?= $s['id'] ?>)">
                                        <i class="fa fa-trash"></i>
                                    </button>

                                </div>

                            </div>

                        </div>

                    <?php endforeach; ?>

                </div>

            </div>

        </div>



        <!-- =================================================
QUESTIONS
================================================= -->

        <div class="col-md-8">

            <!-- ADD QUESTION -->

            <div class="card shadow-sm mb-4">

                <div class="card-header bg-info text-white">
                    Add Question
                </div>

                <div class="card-body">

                    <form id="questionForm">

                        <input type="hidden" name="ajax" value="add_question">

                        <input type="hidden" name="service_category_id" value="<?= $serviceId ?>">

                        <div class="row">

                            <div class="col-md-6 mb-3">

                                <label>Section</label>

                                <select name="section_id" class="form-control">

                                    <?php foreach ($sections as $s): ?>

                                        <option value="<?= $s['id'] ?>">
                                            <?= htmlspecialchars($s['title']) ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>

                            </div>

                            <div class="col-md-6 mb-3">

                                <label>Question Type</label>

                                <select name="question_type" class="form-control">

    <option value="single_choice">Single Choice</option>
    <option value="multi_choice">Multi Choice</option>
    <option value="yes_no">Yes / No</option>
    <option value="facility">Facility</option>
    <option value="dropdown">Dropdown</option>
    <option value="text">Text Field</option>

</select>

                            </div>

                            <div class="mb-3">

                                <label>Question Text</label>

                                <input type="text" name="question_text" class="form-control" required>

                            </div>


                            <div class="mb-3">

                                <label class="fw-bold">Options</label>

                                <div id="optionFields">

                                    <div class="row g-2 option-row mb-2">

                                        <div class="col-md-8">
                                            <input type="text" name="option_text[]" class="form-control"
                                                placeholder="Option text">
                                        </div>

                                        <div class="col-md-3">
                                            <input type="number" name="option_score[]" class="form-control"
                                                placeholder="Score">
                                        </div>

                                        <div class="col-md-1">
                                            <button type="button" class="btn btn-danger btn-sm"
                                                onclick="removeOption(this)">
                                                <i class="fa fa-times"></i>
                                            </button>
                                        </div>

                                    </div>

                                </div>

                                <button type="button" class="btn btn-outline-primary btn-sm mt-2"
                                    onclick="addOptionField()">
                                    <i class="fa fa-plus"></i> Add Option
                                </button>

                            </div>


                        </div>


                        <div class="row">

                            <div class="col-md-4 mb-3">

                                <label>Max Score</label>

                                <input type="number" name="max_score" value="5" class="form-control">

                            </div>

                            <div class="col-md-4 mb-3">

                                <label>Weight</label>

                                <input type="number" step="0.01" name="weight" value="1" class="form-control">

                            </div>

                            <div class="col-md-4 mb-3">

                                <label>Sort Order</label>

                                <input type="number" name="sort_order" value="1" class="form-control">

                            </div>

                        </div>

                        <button type="button" class="btn btn-success w-100" onclick="saveQuestion()">
                            Add Question
                        </button>

                    </form>

                </div>

            </div>


            <!-- ================= QUESTIONS LIST ================= -->

            <div class="card shadow-sm">

                <div class="card-header">
                    Questions
                </div>
                <div class="card-body">
                    <div class="accordion" id="questionAccordion">

                        <?php foreach ($questions as $q): ?>

                            <div class="accordion-item">

                                <h2 class="accordion-header" id="heading<?= $q['id'] ?>">

                                    <div class="d-flex w-100 align-items-center">

                                        <button class="accordion-button" onclick="toggleQuestion(<?= $q['id'] ?>)">

                                            <strong><?= htmlspecialchars($q['question_text']) ?></strong>

                                            <span class="badge bg-secondary ms-2">
                                                <?= $q['question_type'] ?>
                                            </span>

                                        </button>

                                        <div class="ms-2">

                                            <button class="btn btn-sm btn-outline-primary" onclick="event.stopPropagation(); openEditQuestion(
<?= $q['id'] ?>,
'<?= htmlspecialchars($q['question_text'], ENT_QUOTES) ?>',
'<?= $q['question_type'] ?>',
<?= $q['max_score'] ?>,
<?= $q['weight'] ?>,
<?= $q['sort_order'] ?>
)">
                                                <i class="fa fa-pen"></i>
                                            </button>

                                            <button class="btn btn-sm btn-outline-danger"
                                                onclick="event.stopPropagation(); confirmDeleteQuestion(<?= $q['id'] ?>)">
                                                <i class="fa fa-trash"></i>
                                            </button>

                                        </div>

                                    </div>

                                </h2>


                                <div id="collapse<?= $q['id'] ?>" class="accordion-collapse collapse">

                                    <div class="accordion-body">

                                        <strong>Section:</strong>
                                        <?= htmlspecialchars($q['section_name']) ?>

                                        <hr>

                                        <strong>Options</strong>

                                        <?php foreach ($options as $op): ?>
                                            <?php if ($op['question_id'] == $q['id']): ?>

                                                <div class="d-flex justify-content-between align-items-center mt-2">

                                                    <div>

                                                        <?= htmlspecialchars($op['option_text']) ?>

                                                        <span class="badge bg-success ms-2">
                                                            Score <?= $op['score'] ?>
                                                        </span>

                                                    </div>

                                                    <div>

                                                        <button class="btn btn-sm btn-outline-primary" onclick="openEditOption(
<?= $op['id'] ?>,
'<?= htmlspecialchars($op['option_text'], ENT_QUOTES) ?>',
<?= $op['score'] ?>
)">
                                                            <i class="fa fa-pen"></i>
                                                        </button>

                                                        <button class="btn btn-sm btn-outline-danger"
                                                            onclick="deleteOption(<?= $op['id'] ?>)">
                                                            <i class="fa fa-trash"></i>
                                                        </button>

                                                    </div>

                                                </div>

                                            <?php endif; ?>
                                        <?php endforeach; ?>


                                        <hr>

                                        <div class="input-group input-group-sm">

                                            <input type="text" class="form-control" placeholder="Option text"
                                                id="opt_text_<?= $q['id'] ?>">

                                            <input type="number" class="form-control" style="max-width:120px"
                                                placeholder="Score" id="opt_score_<?= $q['id'] ?>">

                                            <button class="btn btn-success" onclick="addOption(<?= $q['id'] ?>)">
                                                Add
                                            </button>

                                        </div>

                                    </div>

                                </div>

                            </div>

                        <?php endforeach; ?>
                        
                        <div class="d-flex justify-content-center mt-3">

    <nav>
        <ul class="pagination">

            <!-- Previous -->
            <li class="page-item <?= ($page <= 1) ? 'disabled' : '' ?>">
                <a class="page-link"
                   href="?service_id=<?= $serviceId ?>&page=<?= $page - 1 ?>">
                    Previous
                </a>
            </li>

            <!-- Pages -->
            <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                <li class="page-item <?= ($i == $page) ? 'active' : '' ?>">
                    <a class="page-link"
                       href="?service_id=<?= $serviceId ?>&page=<?= $i ?>">
                        <?= $i ?>
                    </a>
                </li>
            <?php endfor; ?>

            <!-- Next -->
            <li class="page-item <?= ($page >= $totalPages) ? 'disabled' : '' ?>">
                <a class="page-link"
                   href="?service_id=<?= $serviceId ?>&page=<?= $page + 1 ?>">
                    Next
                </a>
            </li>

        </ul>
    </nav>

</div>

                    </div>
                </div>
            </div>
        </div>
        </div>
</main>
        
        <div class="modal fade" id="editSectionModal">

            <div class="modal-dialog">

                <div class="modal-content">

                    <div class="modal-header">
                        <h5>Edit Section</h5>
                        <button class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                        <input type="hidden" id="edit_section_id">

                        <div class="mb-3">
                            <label>Title</label>
                            <input type="text" id="edit_section_title" class="form-control">
                        </div>

                        <div class="mb-3">
                            <label>Description</label>
                            <textarea id="edit_section_desc" class="form-control"></textarea>
                        </div>

                        <div class="mb-3">
                            <label>Sort Order</label>
                            <input type="number" id="edit_section_sort" class="form-control">
                        </div>

                    </div>

                    <div class="modal-footer">

                        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button class="btn btn-primary" onclick="updateSection()">
                            Save Changes
                        </button>

                    </div>

                </div>
            </div>
        </div>

        <div class="modal fade" id="editOptionModal">

            <div class="modal-dialog">

                <div class="modal-content">

                    <div class="modal-header">
                        <h5>Edit Option</h5>
                        <button class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                        <input type="hidden" id="edit_opt_id">

                        <div class="mb-3">
                            <label>Option Text</label>
                            <input type="text" id="edit_opt_text" class="form-control">
                        </div>

                        <div class="mb-3">
                            <label>Score</label>
                            <input type="number" id="edit_opt_score" class="form-control">
                        </div>

                    </div>

                    <div class="modal-footer">

                        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button class="btn btn-primary" onclick="updateOption()">
                            Save
                        </button>

                    </div>

                </div>
            </div>
        </div>

        <div class="modal fade" id="editQuestionModal">

            <div class="modal-dialog">

                <div class="modal-content">

                    <div class="modal-header">
                        <h5>Edit Question</h5>
                        <button class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">

                        <input type="hidden" id="edit_q_id">

                        <div class="mb-3">
                            <label>Question</label>
                            <input type="text" id="edit_q_text" class="form-control">
                        </div>

                        <div class="mb-3">
                            <label>Type</label>
                            <select id="edit_q_type" class="form-control">

    <option value="single_choice">Single Choice</option>
    <option value="multi_choice">Multi Choice</option>
    <option value="yes_no">Yes / No</option>
    <option value="facility">Facility</option>
    <option value="dropdown">Dropdown</option>
    <option value="text">Text Field</option>

</select>
                        </div>

                        <div class="row">

                            <div class="col">
                                <label>Max Score</label>
                                <input type="number" id="edit_q_score" class="form-control">
                            </div>

                            <div class="col">
                                <label>Weight</label>
                                <input type="number" step="0.01" id="edit_q_weight" class="form-control">
                            </div>

                            <div class="col">
                                <label>Sort</label>
                                <input type="number" id="edit_q_sort" class="form-control">
                            </div>

                        </div>

                    </div>

                    <div class="modal-footer">

                        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>

                        <button class="btn btn-primary" onclick="updateQuestion()">
                            Save Changes
                        </button>

                    </div>

                </div>
            </div>
        </div>

        <div class="modal fade" id="confirmDeleteModal">

            <div class="modal-dialog">

                <div class="modal-content">

                    <div class="modal-header">
                        <h5 class="modal-title">Confirm Delete</h5>
                        <button class="btn-close" data-bs-dismiss="modal"></button>
                    </div>

                    <div class="modal-body">
                        Are you sure you want to delete this item?
                    </div>

                    <div class="modal-footer">
                        <button class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button class="btn btn-danger" id="confirmDeleteBtn">Delete</button>
                    </div>

                </div>
            </div>
        </div>

        <script>
            function addOptionField() {

                let container = document.getElementById('optionFields')

                let html = `
<div class="row g-2 option-row mb-2">

<div class="col-md-8">
<input type="text" name="option_text[]" class="form-control" placeholder="Option text">
</div>

<div class="col-md-3">
<input type="number" name="option_score[]" class="form-control" placeholder="Score">
</div>

<div class="col-md-1">
<button type="button" class="btn btn-danger btn-sm" onclick="removeOption(this)">
<i class="fa fa-times"></i>
</button>
</div>

</div>
`

                container.insertAdjacentHTML('beforeend', html)

            }


            function removeOption(btn) {
                btn.closest('.option-row').remove()
            }
        </script>

        <script>
            function toggleQuestion(id) {

                const el = document.getElementById("collapse" + id)

                if (el.classList.contains("show")) {

                    el.classList.remove("show")

                } else {

                    document.querySelectorAll(".accordion-collapse").forEach(e => {
                        e.classList.remove("show")
                    })

                    el.classList.add("show")
                }
            }
        </script>
        <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"></script>
        <script>
            function openEditSection(id, title, desc, sort) {

                document.getElementById('edit_section_id').value = id
                document.getElementById('edit_section_title').value = title
                document.getElementById('edit_section_desc').value = desc
                document.getElementById('edit_section_sort').value = sort

                let modal = new bootstrap.Modal(document.getElementById('editSectionModal'))
                modal.show()
            }


            function updateSection() {

                let fd = new FormData()

                fd.append('ajax', 'edit_section')
                fd.append('id', document.getElementById('edit_section_id').value)
                fd.append('title', document.getElementById('edit_section_title').value)
                fd.append('description', document.getElementById('edit_section_desc').value)
                fd.append('sort_order', document.getElementById('edit_section_sort').value)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }



            function openEditQuestion(id, text, type, score, weight, sort) {

                document.getElementById('edit_q_id').value = id
                document.getElementById('edit_q_text').value = text
                document.getElementById('edit_q_type').value = type
                document.getElementById('edit_q_score').value = score
                document.getElementById('edit_q_weight').value = weight
                document.getElementById('edit_q_sort').value = sort

                new bootstrap.Modal(document.getElementById('editQuestionModal')).show()

            }


            function updateQuestion() {

                let fd = new FormData()

                fd.append('ajax', 'edit_question')
                fd.append('id', document.getElementById('edit_q_id').value)
                fd.append('question_text', document.getElementById('edit_q_text').value)
                fd.append('question_type', document.getElementById('edit_q_type').value)
                fd.append('max_score', document.getElementById('edit_q_score').value)
                fd.append('weight', document.getElementById('edit_q_weight').value)
                fd.append('sort_order', document.getElementById('edit_q_sort').value)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }

            function openEditOption(id, text, score) {

                document.getElementById('edit_opt_id').value = id
                document.getElementById('edit_opt_text').value = text
                document.getElementById('edit_opt_score').value = score

                new bootstrap.Modal(document.getElementById('editOptionModal')).show()

            }


            function updateOption() {

                let fd = new FormData()

                fd.append('ajax', 'edit_option')
                fd.append('id', document.getElementById('edit_opt_id').value)
                fd.append('option_text', document.getElementById('edit_opt_text').value)
                fd.append('score', document.getElementById('edit_opt_score').value)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }
        </script>
        <script>
            let deleteType = null
            let deleteId = null

            function confirmDeleteSection(id) {
                deleteType = 'section'
                deleteId = id
                new bootstrap.Modal(document.getElementById('confirmDeleteModal')).show()
            }

            function confirmDeleteQuestion(id) {
                deleteType = 'question'
                deleteId = id
                new bootstrap.Modal(document.getElementById('confirmDeleteModal')).show()
            }

            document.getElementById('confirmDeleteBtn').onclick = function () {

                let fd = new FormData()

                if (deleteType === 'section') fd.append('ajax', 'delete_section')
                if (deleteType === 'question') fd.append('ajax', 'delete_question')

                fd.append('id', deleteId)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())
            }
        </script>

        <script>

            function addOption(qid) {

                let fd = new FormData()

                fd.append('ajax', 'add_option')
                fd.append('question_id', qid)
                fd.append('option_text', document.getElementById('opt_text_' + qid).value)
                fd.append('score', document.getElementById('opt_score_' + qid).value)
                fd.append('sort_order', 1)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }



            function deleteOption(id) {

                let fd = new FormData()

                fd.append('ajax', 'delete_option')
                fd.append('id', id)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }


            function deleteSection(id) {

                let fd = new FormData()

                fd.append('ajax', 'delete_section')
                fd.append('id', id)

                fetch('', { method: 'POST', body: fd })
                    .then(r => r.json())
                    .then(() => location.reload())

            }

        </script>
        
        <script>
function saveSection() {

    let form = document.getElementById('sectionForm');
    let fd = new FormData(form);

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(res => res.json())
    .then(data => {

        if (data.success) {
            alert('Section added successfully');
            location.reload();
        } else {
            alert('Error adding section');
        }

    })
    .catch(err => {
        console.error(err);
        alert('Request failed');
    });
}
</script>

<script>
function saveQuestion() {

    let form = document.getElementById('questionForm');
    let fd = new FormData(form);

    fetch('', {
        method: 'POST',
        body: fd
    })
    .then(res => res.json())
    .then(data => {

        if (data.success) {
            alert('Question added successfully');
            location.reload();
        } else {
            alert('Error adding question');
        }

    })
    .catch(err => {
        console.error(err);
        alert('Request failed');
    });
}
</script>

<script>
document.addEventListener('change', function(e){

    if(e.target.name === 'question_type'){

        const optionsBox = document.getElementById('optionFields');

        if(e.target.value === 'text'){
            optionsBox.style.display = 'none';
        }else{
            optionsBox.style.display = 'block';
        }
    }
});
</script>

        <?php include "../../includes/footer.php"; ?>