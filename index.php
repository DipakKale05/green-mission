
<?php
session_start();

$host = "localhost";
$username = "root";
$password = "";
$database = "green_campus";

try {
    $pdo = new PDO(
        "mysql:host=$host;charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$database` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `$database`");

    $pdo->exec("CREATE TABLE IF NOT EXISTS visits (
        id INT AUTO_INCREMENT PRIMARY KEY,
        visit_date DATE NOT NULL,
        location VARCHAR(255) NOT NULL,
        activity VARCHAR(255) NOT NULL,
        quantity INT DEFAULT 0,
        students INT DEFAULT 0,
        alive INT DEFAULT 0,
        photo VARCHAR(500),
        description TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS trees (
        id INT AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(255) NOT NULL,
        type VARCHAR(100) NOT NULL,
        quantity INT DEFAULT 0,
        photo VARCHAR(500),
        description TEXT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $uploadDir = __DIR__ . "/uploads/";

    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0775, true);
    }

} catch (Throwable $e) {
    die("Database Error: " . htmlspecialchars($e->getMessage()));
}

function jsonResponse($data) {
    header("Content-Type: application/json; charset=utf-8");
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

function checkAdmin() {
    if (empty($_SESSION["admin"])) {
        jsonResponse(["success" => false, "message" => "Please login first."]);
    }
}

function getOldPhoto($pdo, $table, $id) {
    if (!$id) return "";
    $stmt = $pdo->prepare("SELECT photo FROM `$table` WHERE id=?");
    $stmt->execute([$id]);
    return $stmt->fetchColumn() ?: "";
}

function removePhoto($photo) {
    if ($photo && strpos($photo, "uploads/") === 0) {
        $path = __DIR__ . "/" . $photo;
        if (is_file($path)) unlink($path);
    }
}

function savePhoto($oldPhoto = "") {
    if (!isset($_FILES["photo"]) || $_FILES["photo"]["error"] === UPLOAD_ERR_NO_FILE) {
        return $oldPhoto;
    }

    if ($_FILES["photo"]["error"] !== UPLOAD_ERR_OK) {
        jsonResponse(["success" => false, "message" => "Photo upload error."]);
    }

    if ($_FILES["photo"]["size"] > 700 * 1024) {
        jsonResponse(["success" => false, "message" => "Photo must be below 700 KB."]);
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($_FILES["photo"]["tmp_name"]);

    $allowed = [
        "image/jpeg" => "jpg",
        "image/png" => "png",
        "image/webp" => "webp",
        "image/gif" => "gif"
    ];

    if (!isset($allowed[$mime])) {
        jsonResponse(["success" => false, "message" => "Only JPG, PNG, WEBP and GIF images are allowed."]);
    }

    $filename = bin2hex(random_bytes(16)) . "." . $allowed[$mime];
    $destination = __DIR__ . "/uploads/" . $filename;

    if (!move_uploaded_file($_FILES["photo"]["tmp_name"], $destination)) {
        jsonResponse(["success" => false, "message" => "Unable to save photo."]);
    }

    if ($oldPhoto) removePhoto($oldPhoto);

    return "uploads/" . $filename;
}

/* API HANDLER */

$action = $_GET["action"] ?? "";

if ($action !== "") {
    try {
        switch ($action) {

            case "status":
                jsonResponse([
                    "success" => true,
                    "loggedIn" => !empty($_SESSION["admin"])
                ]);
                break;

            case "login":
                if (($_POST["password"] ?? "") === "admin123") {
                    session_regenerate_id(true);
                    $_SESSION["admin"] = true;
                    jsonResponse(["success" => true, "message" => "Login successful"]);
                }
                jsonResponse(["success" => false, "message" => "Incorrect password"]);
                break;

            case "logout":
                $_SESSION = [];
                session_destroy();
                jsonResponse(["success" => true]);
                break;

            case "list":
                $visits = $pdo->query("SELECT * FROM visits ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);
                $trees = $pdo->query("SELECT * FROM trees ORDER BY id DESC")->fetchAll(PDO::FETCH_ASSOC);

                jsonResponse([
                    "success" => true,
                    "visits" => $visits,
                    "trees" => $trees
                ]);
                break;

            case "save_visit":
                checkAdmin();

                $id = (int)($_POST["id"] ?? 0);
                $date = $_POST["date"] ?? "";
                $location = trim($_POST["location"] ?? "");
                $activity = trim($_POST["activity"] ?? "");
                $quantity = (int)($_POST["quantity"] ?? 0);
                $students = (int)($_POST["students"] ?? 0);
                $alive = (int)($_POST["alive"] ?? 0);
                $description = trim($_POST["description"] ?? "");

                if (!$date || !$location || !$activity || $quantity < 0 || $students < 0 || $alive < 0 || $alive > $quantity) {
                    jsonResponse(["success" => false, "message" => "Please enter valid visit details."]);
                }

                $photo = savePhoto(getOldPhoto($pdo, "visits", $id));

                if ($id) {
                    $stmt = $pdo->prepare("UPDATE visits SET visit_date=?, location=?, activity=?, quantity=?, students=?, alive=?, photo=?, description=? WHERE id=?");
                    $stmt->execute([$date, $location, $activity, $quantity, $students, $alive, $photo, $description, $id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO visits (visit_date, location, activity, quantity, students, alive, photo, description) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                    $stmt->execute([$date, $location, $activity, $quantity, $students, $alive, $photo, $description]);
                }

                jsonResponse(["success" => true, "message" => "Visit saved"]);
                break;

            case "save_tree":
                checkAdmin();

                $id = (int)($_POST["id"] ?? 0);
                $name = trim($_POST["name"] ?? "");
                $type = trim($_POST["type"] ?? "");
                $quantity = (int)($_POST["quantity"] ?? 0);
                $description = trim($_POST["description"] ?? "");

                if (!$name || !$type || $quantity < 0) {
                    jsonResponse(["success" => false, "message" => "Please enter valid tree details."]);
                }

                $photo = savePhoto(getOldPhoto($pdo, "trees", $id));

                if ($id) {
                    $stmt = $pdo->prepare("UPDATE trees SET name=?, type=?, quantity=?, photo=?, description=? WHERE id=?");
                    $stmt->execute([$name, $type, $quantity, $photo, $description, $id]);
                } else {
                    $stmt = $pdo->prepare("INSERT INTO trees (name, type, quantity, photo, description) VALUES (?, ?, ?, ?, ?)");
                    $stmt->execute([$name, $type, $quantity, $photo, $description]);
                }

                jsonResponse(["success" => true, "message" => "Tree saved"]);
                break;

            case "delete_visit":
                checkAdmin();
                $id = (int)($_POST["id"] ?? 0);
                $photo = getOldPhoto($pdo, "visits", $id);
                $stmt = $pdo->prepare("DELETE FROM visits WHERE id=?");
                $stmt->execute([$id]);
                removePhoto($photo);
                jsonResponse(["success" => true]);
                break;

            case "delete_tree":
                checkAdmin();
                $id = (int)($_POST["id"] ?? 0);
                $photo = getOldPhoto($pdo, "trees", $id);
                $stmt = $pdo->prepare("DELETE FROM trees WHERE id=?");
                $stmt->execute([$id]);
                removePhoto($photo);
                jsonResponse(["success" => true]);
                break;

            default:
                jsonResponse(["success" => false, "message" => "Invalid action"]);
        }

    } catch (Throwable $e) {
        jsonResponse(["success" => false, "message" => $e->getMessage()]);
    }
}
?>
<!DOCTYPE html>
<html lang="mr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Green Campus Mission | वृक्षारोपण अभियान</title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<style>
*{margin:0;padding:0;box-sizing:border-box}
body{font-family:'Noto Sans Devanagari',sans-serif;background:#f5faf5;color:#263b2b}
.navbar{background:#075c38;padding:12px 0}
.navbar-brand{color:white!important;font-weight:800;font-size:21px}
.nav-link{color:white!important;font-weight:500;margin-left:12px}
.nav-link:hover{color:#c5f6d5!important}
.college-logo{width:58px;height:58px;object-fit:contain;background:white;border-radius:50%;padding:4px}
.hero{min-height:530px;display:flex;align-items:center;color:white;background:linear-gradient(rgba(0,55,30,.78),rgba(0,55,30,.78)),url('https://images.unsplash.com/photo-1448375240586-882707db888b?w=1600') center/cover}
.hero h1{font-size:clamp(35px,5vw,58px);font-weight:800}
.hero p{font-size:19px;margin-top:20px}
.btn-green{background:#087443;color:white;border:none;padding:11px 25px;border-radius:8px}
.btn-green:hover{background:#04542f;color:white}
.section{padding:65px 0}
.section-title{text-align:center;color:#075c38;font-weight:800;margin-bottom:12px}
.section-subtitle{text-align:center;color:#68786c;margin-bottom:35px}
.stat-card{background:white;padding:28px 15px;text-align:center;border-radius:15px;box-shadow:0 5px 20px rgba(0,0,0,.06);height:100%}
.stat-card h2{color:#087443;font-weight:800;font-size:35px}
.stat-card p{margin:0;font-weight:600}
.info-card,.tree-card,.visit-card{background:white;border-radius:14px;overflow:hidden;box-shadow:0 5px 20px rgba(0,0,0,.07);height:100%}
.info-card{padding:25px}
.tree-card img,.visit-card img{width:100%;height:210px;object-fit:cover}
.card-content{padding:20px}
.tree-card h5,.visit-card h5{color:#075c38;font-weight:700}
.form-section{background:white;padding:25px;border-radius:14px;box-shadow:0 5px 20px rgba(0,0,0,.06)}
.form-label{font-weight:600}
.form-control,.form-select{padding:11px}
.admin-section{background:#eaf5ed}
.admin-panel{display:none}
.table-responsive{background:white;border-radius:12px;padding:12px}
.table th{background:#075c38;color:white;white-space:nowrap}
footer{background:#063d28;color:white;padding:35px 0;text-align:center}
footer p{margin:5px}
.empty-message{text-align:center;padding:25px;color:#777}
@media(max-width:768px){.hero{min-height:420px;text-align:center}.section{padding:45px 0}}
</style>
</head>

<body>

<nav class="navbar navbar-expand-lg navbar-dark sticky-top">
<div class="container">
<a class="navbar-brand d-flex align-items-center gap-2" href="#home">
<img src="https://encrypted-tbn0.gstatic.com/images?q=tbn:ANd9GcQSScUqSE7IfUVbEslJFfclj2Hlkc-uAxRq3TVw388U7g&s=10" class="college-logo" alt="College Logo">
<span>Green Campus Mission</span>
</a>
<button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav">
<span class="navbar-toggler-icon"></span>
</button>
<div class="collapse navbar-collapse" id="mainNav">
<ul class="navbar-nav ms-auto">
<li class="nav-item"><a class="nav-link" href="#home">मुख्यपृष्ठ</a></li>
<li class="nav-item"><a class="nav-link" href="#about">अभियानाबद्दल</a></li>
<li class="nav-item"><a class="nav-link" href="#statistics">आकडेवारी</a></li>
<li class="nav-item"><a class="nav-link" href="#trees">झाडांची माहिती</a></li>
<li class="nav-item"><a class="nav-link" href="#visits">उपक्रम</a></li>
<li class="nav-item"><a class="nav-link" href="#admin">Admin</a></li>
</ul>
</div>
</div>
</nav>

<section class="hero" id="home">
<div class="container">
<div class="row"><div class="col-lg-8">
<h1>हरित परिसर, सुंदर भविष्य!</h1>
<p>वृक्ष लावा, वृक्ष जगवा आणि पर्यावरणाचे संरक्षण करा. चला, एकत्र येऊन आपला परिसर हिरवागार बनवूया.</p>
<a href="#about" class="btn btn-light btn-lg mt-3">अधिक माहिती</a>
<a href="#visits" class="btn btn-outline-light btn-lg mt-3">उपक्रम पहा</a>
</div></div>
</div>
</section>

<section class="section" id="about">
<div class="container">
<h2 class="section-title">वृक्षारोपण अभियान</h2>
<p class="section-subtitle">निसर्ग संवर्धनासाठी एक छोटासा प्रयत्न</p>
<div class="row g-4">
<div class="col-md-6"><div class="info-card">
<h4 class="text-success fw-bold">आमचे ध्येय</h4>
<p>पर्यावरणाचे संतुलन राखणे, प्रदूषण कमी करणे, जैवविविधतेचे संरक्षण करणे आणि विद्यार्थ्यांमध्ये पर्यावरणाविषयी जागरूकता निर्माण करणे हे या अभियानाचे मुख्य उद्दिष्ट आहे.</p>
</div></div>
<div class="col-md-6"><div class="info-card">
<h4 class="text-success fw-bold">वृक्षांचे महत्त्व</h4>
<p>झाडे आपल्याला ऑक्सिजन, सावली, फळे आणि औषधी वनस्पती देतात. झाडांमुळे मातीची धूप कमी होते आणि पर्यावरणाचा समतोल राखण्यास मदत होते.</p>
</div></div>
</div>
</div>
</section>

<section class="section bg-light" id="statistics">
<div class="container">
<h2 class="section-title">अभियानाची आकडेवारी</h2>
<p class="section-subtitle">आपल्या सामूहिक प्रयत्नांची माहिती</p>
<div class="row g-4">
<div class="col-6 col-lg-3"><div class="stat-card"><h2 id="totalVisits">0</h2><p>एकूण उपक्रम</p></div></div>
<div class="col-6 col-lg-3"><div class="stat-card"><h2 id="totalTrees">0</h2><p>लावलेली झाडे</p></div></div>
<div class="col-6 col-lg-3"><div class="stat-card"><h2 id="totalStudents">0</h2><p>सहभागी विद्यार्थी</p></div></div>
<div class="col-6 col-lg-3"><div class="stat-card"><h2 id="totalAlive">0</h2><p>जिवंत झाडे</p></div></div>
</div>
</div>
</section>

<section class="section" id="trees">
<div class="container">
<h2 class="section-title">झाडांची माहिती</h2>
<p class="section-subtitle">आपल्या परिसरातील विविध वृक्षांची माहिती</p>
<div class="row g-4" id="publicTrees"><div class="col-12"><p class="empty-message">माहिती लोड होत आहे...</p></div></div>
</div>
</section>

<section class="section bg-light" id="visits">
<div class="container">
<h2 class="section-title">वृक्षारोपण उपक्रम</h2>
<p class="section-subtitle">आपल्या अभियानांतर्गत राबवलेले उपक्रम</p>
<div class="row g-4" id="publicVisits"><div class="col-12"><p class="empty-message">माहिती लोड होत आहे...</p></div></div>
</div>
</section>

<section class="section admin-section" id="admin">
<div class="container">
<h2 class="section-title">Admin Panel</h2>
<p class="section-subtitle">अभियानाची माहिती व्यवस्थापित करा</p>

<div class="row justify-content-center" id="loginBox">
<div class="col-md-6 col-lg-5">
<div class="form-section">
<h4 class="text-center text-success mb-4">Admin Login</h4>
<form id="loginForm">
<div class="mb-3">
<label class="form-label">पासवर्ड</label>
<input type="password" class="form-control" id="adminPassword" required>
</div>
<button type="submit" class="btn btn-green w-100">Login</button>
</form>
</div>
</div>
</div>

<div class="admin-panel" id="adminPanel">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-4">
<h4 class="text-success fw-bold">Dashboard</h4>
<button class="btn btn-danger" onclick="logout()">Logout</button>
</div>

<div class="form-section mb-4">
<h5 class="text-success fw-bold mb-3">वृक्षारोपण उपक्रम नोंदणी</h5>
<form id="visitForm">
<input type="hidden" id="visitId">
<div class="row g-3">
<div class="col-md-6"><label class="form-label">दिनांक</label><input type="date" class="form-control" id="visitDate" required></div>
<div class="col-md-6"><label class="form-label">ठिकाण</label><input type="text" class="form-control" id="visitLocation" required></div>
<div class="col-md-6"><label class="form-label">उपक्रमाचे नाव</label><input type="text" class="form-control" id="visitActivity" required></div>
<div class="col-md-6"><label class="form-label">लावलेली झाडे</label><input type="number" min="0" class="form-control" id="visitQuantity" required></div>
<div class="col-md-6"><label class="form-label">सहभागी विद्यार्थी</label><input type="number" min="0" class="form-control" id="visitStudents" required></div>
<div class="col-md-6"><label class="form-label">जिवंत झाडे</label><input type="number" min="0" class="form-control" id="visitAlive" required></div>
<div class="col-md-6"><label class="form-label">फोटो</label><input type="file" class="form-control" id="visitPhoto" accept="image/*"><small class="text-muted">कमाल फोटो आकार: 700 KB</small></div>
<div class="col-md-6"><label class="form-label">वर्णन</label><textarea class="form-control" id="visitDescription" rows="2"></textarea></div>
<div class="col-12">
<button type="submit" class="btn btn-green" id="visitSubmitBtn">उपक्रम सेव्ह करा</button>
<button type="button" class="btn btn-secondary" onclick="resetVisit()">Reset</button>
</div>
</div>
</form>
</div>

<div class="form-section mb-4">
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
<h5 class="text-success fw-bold">उपक्रम नोंदी</h5>
<button class="btn btn-outline-success" onclick="exportVisits()">Export CSV</button>
</div>
<div class="table-responsive">
<table class="table table-bordered table-hover align-middle">
<thead><tr><th>अ.क्र.</th><th>दिनांक</th><th>ठिकाण</th><th>उपक्रम</th><th>झाडे</th><th>विद्यार्थी</th><th>जिवंत झाडे</th><th>कृती</th></tr></thead>
<tbody id="visitRecords"><tr><td colspan="8" class="text-center">माहिती लोड होत आहे...</td></tr></tbody>
</table>
</div>
</div>

<div class="form-section mb-4">
<h5 class="text-success fw-bold mb-3">झाडांची माहिती जोडा</h5>
<form id="treeForm">
<input type="hidden" id="treeId">
<div class="row g-3">
<div class="col-md-6"><label class="form-label">झाडाचे नाव</label><input type="text" class="form-control" id="treeName" required></div>
<div class="col-md-6">
<label class="form-label">झाडाचा प्रकार</label>
<select class="form-select" id="treeType" required>
<option value="">प्रकार निवडा</option>
<option value="फळझाड">फळझाड</option>
<option value="औषधी झाड">औषधी झाड</option>
<option value="सावलीचे झाड">सावलीचे झाड</option>
<option value="इतर">इतर</option>
</select>
</div>
<div class="col-md-6"><label class="form-label">झाडांची संख्या</label><input type="number" min="0" class="form-control" id="treeQuantity" required></div>
<div class="col-md-6"><label class="form-label">फोटो</label><input type="file" class="form-control" id="treePhoto" accept="image/*"><small class="text-muted">कमाल फोटो आकार: 700 KB</small></div>
<div class="col-12"><label class="form-label">वर्णन</label><textarea class="form-control" id="treeDescription" rows="3"></textarea></div>
<div class="col-12">
<button type="submit" class="btn btn-green" id="treeSubmitBtn">झाड सेव्ह करा</button>
<button type="button" class="btn btn-secondary" onclick="resetTree()">Reset</button>
</div>
</div>
</form>
</div>

<div class="form-section">
<div class="d-flex justify-content-between flex-wrap gap-2 mb-3">
<h5 class="text-success fw-bold">झाडांच्या नोंदी</h5>
<button class="btn btn-outline-success" onclick="exportTrees()">Export CSV</button>
</div>
<div class="table-responsive">
<table class="table table-bordered table-hover align-middle">
<thead><tr><th>अ.क्र.</th><th>झाडाचे नाव</th><th>प्रकार</th><th>संख्या</th><th>कृती</th></tr></thead>
<tbody id="treeRecords"><tr><td colspan="5" class="text-center">माहिती लोड होत आहे...</td></tr></tbody>
</table>
</div>
</div>
</div>
</div>
</section>

<footer>
<div class="container">
<h4 class="fw-bold">Green Campus Mission</h4>
<p>वृक्ष लावा, वृक्ष जगवा, पर्यावरण वाचवा!</p>
<p>तुमच्या कॉलेजचे अधिकृत नाव</p>
<p>दहलेवाडी, नाशिक, महाराष्ट्र - 422212</p>
<hr>
<p>© 2026 Green Campus Mission. All Rights Reserved.</p>
</div>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
let visits = [];
let trees = [];
let loggedIn = false;

const API = window.location.pathname;
const placeholder = "https://images.unsplash.com/photo-1448375240586-882707db888b?w=600";

async function api(action, data = null) {
    const options = {};
    if (data) {
        options.method = "POST";
        options.body = data;
    }

    const response = await fetch(API + "?action=" + encodeURIComponent(action), options);
    const result = await response.json();

    if (!response.ok || result.success === false) {
        throw new Error(result.message || "Request failed");
    }
    return result;
}

function escapeHTML(value) {
    return String(value ?? "").replace(/[&<>"']/g, c => ({
        "&": "&amp;",
        "<": "&lt;",
        ">": "&gt;",
        '"': "&quot;",
        "'": "&#039;"
    })[c]);
}

function imagePath(path) {
    return path ? escapeHTML(path) : placeholder;
}

async function loadData() {
    const data = await api("list");

    visits = (data.visits || []).map(v => ({
        id: Number(v.id),
        date: v.visit_date,
        location: v.location,
        activity: v.activity,
        quantity: Number(v.quantity),
        students: Number(v.students),
        alive: Number(v.alive),
        photo: v.photo,
        description: v.description
    }));

    trees = (data.trees || []).map(t => ({
        id: Number(t.id),
        name: t.name,
        type: t.type,
        quantity: Number(t.quantity),
        photo: t.photo,
        description: t.description
    }));

    renderAll();
}

function renderAll() {
    renderStats();
    renderPublic();
    renderAdmin();
}

function renderStats() {
    document.getElementById("totalVisits").textContent = visits.length;
    document.getElementById("totalTrees").textContent = visits.reduce((s, v) => s + v.quantity, 0);
    document.getElementById("totalStudents").textContent = visits.reduce((s, v) => s + v.students, 0);
    document.getElementById("totalAlive").textContent = visits.reduce((s, v) => s + v.alive, 0);
}

function renderPublic() {
    const treeContainer = document.getElementById("publicTrees");
    const visitContainer = document.getElementById("publicVisits");

    treeContainer.innerHTML = trees.length ? trees.map(t => `
        <div class="col-md-6 col-lg-4">
            <div class="tree-card">
                <img src="${imagePath(t.photo)}" onerror="this.src='${placeholder}'" alt="झाडाचा फोटो">
                <div class="card-content">
                    <h5>${escapeHTML(t.name)}</h5>
                    <p><strong>प्रकार:</strong> ${escapeHTML(t.type)}</p>
                    <p><strong>संख्या:</strong> ${t.quantity}</p>
                    <p>${escapeHTML(t.description)}</p>
                </div>
            </div>
        </div>
    `).join("") : '<div class="col-12"><p class="empty-message">अद्याप झाडांची माहिती उपलब्ध नाही.</p></div>';

    visitContainer.innerHTML = visits.length ? visits.map(v => `
        <div class="col-md-6 col-lg-4">
            <div class="visit-card">
                <img src="${imagePath(v.photo)}" onerror="this.src='${placeholder}'" alt="उपक्रमाचा फोटो">
                <div class="card-content">
                    <h5>${escapeHTML(v.activity)}</h5>
                    <p><strong>दिनांक:</strong> ${escapeHTML(v.date)}</p>
                    <p><strong>ठिकाण:</strong> ${escapeHTML(v.location)}</p>
                    <p><strong>झाडे:</strong> ${v.quantity}</p>
                    <p><strong>विद्यार्थी:</strong> ${v.students}</p>
                    <p><strong>जिवंत झाडे:</strong> ${v.alive}</p>
                    <p>${escapeHTML(v.description)}</p>
                </div>
            </div>
        </div>
    `).join("") : '<div class="col-12"><p class="empty-message">अद्याप कोणताही उपक्रम नोंदवलेला नाही.</p></div>';
}

function renderAdmin() {
    document.getElementById("visitRecords").innerHTML = visits.length ? visits.map((v, i) => `
        <tr>
            <td>${i + 1}</td>
            <td>${escapeHTML(v.date)}</td>
            <td>${escapeHTML(v.location)}</td>
            <td>${escapeHTML(v.activity)}</td>
            <td>${v.quantity}</td>
            <td>${v.students}</td>
            <td>${v.alive}</td>
            <td>
                <button class="btn btn-sm btn-warning mb-1" onclick="editVisit(${v.id})">Edit</button>
                <button class="btn btn-sm btn-danger mb-1" onclick="deleteVisit(${v.id})">Delete</button>
            </td>
        </tr>
    `).join("") : '<tr><td colspan="8" class="text-center">नोंदी उपलब्ध नाहीत.</td></tr>';

    document.getElementById("treeRecords").innerHTML = trees.length ? trees.map((t, i) => `
        <tr>
            <td>${i + 1}</td>
            <td>${escapeHTML(t.name)}</td>
            <td>${escapeHTML(t.type)}</td>
            <td>${t.quantity}</td>
            <td>
                <button class="btn btn-sm btn-warning mb-1" onclick="editTree(${t.id})">Edit</button>
                <button class="btn btn-sm btn-danger mb-1" onclick="deleteTree(${t.id})">Delete</button>
            </td>
        </tr>
    `).join("") : '<tr><td colspan="5" class="text-center">नोंदी उपलब्ध नाहीत.</td></tr>';
}

function showAdmin() {
    document.getElementById("loginBox").style.display = "none";
    document.getElementById("adminPanel").style.display = "block";
    loggedIn = true;
}

function showLogin() {
    document.getElementById("loginBox").style.display = "block";
    document.getElementById("adminPanel").style.display = "none";
    loggedIn = false;
}

document.getElementById("loginForm").addEventListener("submit", async function(e) {
    e.preventDefault();
    const fd = new FormData();
    fd.append("password", document.getElementById("adminPassword").value);

    try {
        await api("login", fd);
        showAdmin();
        document.getElementById("adminPassword").value = "";
        await loadData();
        alert("Login यशस्वी!");
    } catch (error) {
        alert(error.message);
    }
});

async function logout() {
    try {
        await api("logout");
        showLogin();
        alert("Logout यशस्वी!");
    } catch (error) {
        alert(error.message);
    }
}

document.getElementById("visitForm").addEventListener("submit", async function(e) {
    e.preventDefault();
    if (!loggedIn) return alert("कृपया Admin Login करा.");

    const quantity = Number(document.getElementById("visitQuantity").value);
    const alive = Number(document.getElementById("visitAlive").value);

    if (alive > quantity) return alert("जिवंत झाडांची संख्या लावलेल्या झाडांपेक्षा जास्त असू शकत नाही.");

    const fd = new FormData();
    fd.append("id", document.getElementById("visitId").value);
    fd.append("date", document.getElementById("visitDate").value);
    fd.append("location", document.getElementById("visitLocation").value);
    fd.append("activity", document.getElementById("visitActivity").value);
    fd.append("quantity", quantity);
    fd.append("students", document.getElementById("visitStudents").value);
    fd.append("alive", alive);
    fd.append("description", document.getElementById("visitDescription").value);

    const photo = document.getElementById("visitPhoto").files[0];
    if (photo) fd.append("photo", photo);

    try {
        await api("save_visit", fd);
        resetVisit();
        await loadData();
        alert("उपक्रमाची माहिती सेव्ह झाली!");
    } catch (error) {
        alert(error.message);
    }
});

document.getElementById("treeForm").addEventListener("submit", async function(e) {
    e.preventDefault();
    if (!loggedIn) return alert("कृपया Admin Login करा.");

    const fd = new FormData();
    fd.append("id", document.getElementById("treeId").value);
    fd.append("name", document.getElementById("treeName").value);
    fd.append("type", document.getElementById("treeType").value);
    fd.append("quantity", document.getElementById("treeQuantity").value);
    fd.append("description", document.getElementById("treeDescription").value);

    const photo = document.getElementById("treePhoto").files[0];
    if (photo) fd.append("photo", photo);

    try {
        await api("save_tree", fd);
        resetTree();
        await loadData();
        alert("झाडाची माहिती सेव्ह झाली!");
    } catch (error) {
        alert(error.message);
    }
});

function editVisit(id) {
    const v = visits.find(x => x.id === id);
    if (!v) return;

    document.getElementById("visitId").value = v.id;
    document.getElementById("visitDate").value = v.date;
    document.getElementById("visitLocation").value = v.location;
    document.getElementById("visitActivity").value = v.activity;
    document.getElementById("visitQuantity").value = v.quantity;
    document.getElementById("visitStudents").value = v.students;
    document.getElementById("visitAlive").value = v.alive;
    document.getElementById("visitDescription").value = v.description || "";
    document.getElementById("visitSubmitBtn").textContent = "बदल सेव्ह करा";
    document.getElementById("visitForm").scrollIntoView({behavior: "smooth"});
}

function editTree(id) {
    const t = trees.find(x => x.id === id);
    if (!t) return;

    document.getElementById("treeId").value = t.id;
    document.getElementById("treeName").value = t.name;
    document.getElementById("treeType").value = t.type;
    document.getElementById("treeQuantity").value = t.quantity;
    document.getElementById("treeDescription").value = t.description || "";
    document.getElementById("treeSubmitBtn").textContent = "बदल सेव्ह करा";
    document.getElementById("treeForm").scrollIntoView({behavior: "smooth"});
}

function resetVisit() {
    document.getElementById("visitForm").reset();
    document.getElementById("visitId").value = "";
    document.getElementById("visitSubmitBtn").textContent = "उपक्रम सेव्ह करा";
}

function resetTree() {
    document.getElementById("treeForm").reset();
    document.getElementById("treeId").value = "";
    document.getElementById("treeSubmitBtn").textContent = "झाड सेव्ह करा";
}

async function deleteVisit(id) {
    if (!confirm("हा उपक्रम डिलीट करायचा आहे का?")) return;
    const fd = new FormData();
    fd.append("id", id);

    try {
        await api("delete_visit", fd);
        await loadData();
        alert("उपक्रम डिलीट झाला.");
    } catch (error) {
        alert(error.message);
    }
}

async function deleteTree(id) {
    if (!confirm("ही झाडाची नोंद डिलीट करायची आहे का?")) return;
    const fd = new FormData();
    fd.append("id", id);

    try {
        await api("delete_tree", fd);
        await loadData();
        alert("झाडाची नोंद डिलीट झाली.");
    } catch (error) {
        alert(error.message);
    }
}

function downloadCSV(filename, rows) {
    const csv = rows.map(row =>
        row.map(value => '"' + String(value ?? "").replace(/"/g, '""') + '"').join(",")
    ).join("\n");

    const blob = new Blob(["\uFEFF" + csv], {type: "text/csv;charset=utf-8;"});
    const url = URL.createObjectURL(blob);
    const a = document.createElement("a");
    a.href = url;
    a.download = filename;
    a.click();
    URL.revokeObjectURL(url);
}

function exportVisits() {
    const rows = [["Date", "Location", "Activity", "Trees", "Students", "Alive Trees"]];
    visits.forEach(v => rows.push([v.date, v.location, v.activity, v.quantity, v.students, v.alive]));
    downloadCSV("Green_Campus_Visits.csv", rows);
}

function exportTrees() {
    const rows = [["Tree Name", "Type", "Quantity", "Description"]];
    trees.forEach(t => rows.push([t.name, t.type, t.quantity, t.description]));
    downloadCSV("Green_Campus_Trees.csv", rows);
}

async function init() {
    try {
        const status = await api("status");
        if (status.loggedIn) showAdmin();
        else showLogin();
        await loadData();
    } catch (error) {
        console.error(error);
        alert("Server किंवा Database Error: " + error.message);
    }
}

init();
</script>

</body>
</html>
