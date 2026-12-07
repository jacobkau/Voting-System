<?php
session_start();

$isLocal = in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1', '::1']);
ini_set('display_errors', $isLocal ? '1' : '0');
ini_set('display_startup_errors', $isLocal ? '1' : '0');
error_reporting(E_ALL);

require_once __DIR__ . '/conn.php';
require_once __DIR__ . '/cloudinary.php';

use MongoDB\BSON\UTCDateTime;

$message = "";
$messageType = "";

if ($_SERVER["REQUEST_METHOD"] == "POST") {
    $username = trim($_POST['username']);
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $password = trim($_POST['password']);
    
    // Ensure elections is an array and filter empty values
    $selectedElections = isset($_POST['elections']) && is_array($_POST['elections']) ? array_filter($_POST['elections']) : [];
    
    $profilePhoto = $_FILES['profile_photo'] ?? null;

    if (empty($username) || empty($name) || empty($email) || empty($password) || empty($selectedElections)) {
        $message = "All fields are required, including selecting at least one election.";
        $messageType = "error";
    } elseif (strlen($password) < 6) {
        $message = "Password must be at least 6 characters.";
        $messageType = "error";
    } else {
        $passwordHash = password_hash($password, PASSWORD_DEFAULT);
        $profilePhotoUrl = null;

        if (!empty($profilePhoto['name']) && $profilePhoto['error'] === UPLOAD_ERR_OK) {
            $allowedTypes = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
            $fileExt = strtolower(pathinfo($profilePhoto['name'], PATHINFO_EXTENSION));

            if (!in_array($fileExt, $allowedTypes)) {
                $message = "Invalid image type. Only JPG, PNG, GIF, and WEBP are allowed.";
                $messageType = "error";
            } elseif ($profilePhoto['size'] > 2 * 1024 * 1024) {
                $message = "File is too large. Maximum size is 2MB.";
                $messageType = "error";
            } else {
                $uploadedUrl = uploadToCloudinary($profilePhoto['tmp_name'], 'voters');
                if ($uploadedUrl) {
                    $profilePhotoUrl = $uploadedUrl;
                } else {
                    $message = "Failed to upload profile photo. Please try again.";
                    $messageType = "error";
                }
            }
        }

        if (empty($message)) {
            try {
                // Check for existing user
                $checkUser = $db->users->findOne([
                    '$or' => [
                        ['username' => $username],
                        ['email' => $email]
                    ]
                ]);

                if ($checkUser) {
                    $message = "Username or Email already exists.";
                    $messageType = "error";
                } else {
                    // Insert user
                    $result = $db->users->insertOne([
                        'username' => $username,
                        'name' => $name,
                        'email' => $email,
                        'password' => $passwordHash,
                        'profile_photo' => $profilePhotoUrl,
                        'date' => new UTCDateTime()
                    ]);

                    $userId = (string)$result->getInsertedId();

                    // Register for elections
                    $registeredCount = 0;
                    foreach ($selectedElections as $electionId) {
                        // Ensure election ID is a valid string
                        $electionIdStr = trim((string)$electionId);
                        if (empty($electionIdStr)) continue;

                        try {
                            // Check if registration already exists to prevent duplicates
                            $exists = $db->user_elections->countDocuments([
                                'user_id' => $userId,
                                'election_id' => $electionIdStr
                            ]);

                            if ($exists === 0) {
                                $db->user_elections->insertOne([
                                    'user_id' => $userId,
                                    'election_id' => $electionIdStr,
                                    'created_at' => new UTCDateTime()
                                ]);
                                $registeredCount++;
                            }
                        } catch (Exception $e) {
                            error_log("Election registration error for ID {$electionIdStr}: " . $e->getMessage());
                        }
                    }

                    if ($registeredCount > 0) {
                        $message = "Registration successful! You have been registered for " . $registeredCount . " election(s).";
                        $messageType = "success";
                        echo "<script>setTimeout(function(){ window.location.href = 'login.php?registered=success'; }, 2000);</script>";
                    } else {
                        // If user was created but no elections registered, we should still let them log in
                        // but show a warning. For now, we will just say success.
                        $message = "Account created successfully. Please login.";
                        $messageType = "success";
                        echo "<script>setTimeout(function(){ window.location.href = 'login.php?registered=success'; }, 2000);</script>";
                    }
                }
            } catch (Exception $e) {
                error_log("Registration error: " . $e->getMessage());
                $message = "Registration failed. Please try again. Error: " . $e->getMessage();
                $messageType = "error";
            }
        }
    }
}

$electionsCursor = $db->elections->find([], ['sort' => ['start_date' => 1]]);
$allElections = [];
foreach ($electionsCursor as $e) {
    $eArr = (array)$e;
    $eArr['id'] = (string)$eArr['_id'];
    $eArr['live_status'] = effectiveElectionStatus($eArr);
    $allElections[] = $eArr;
}

$activeElections = array_values(array_filter($allElections, function ($e) {
    return in_array($e['live_status'], ['active', 'upcoming'], true);
}));

usort($activeElections, function ($a, $b) {
    $order = ['active' => 1, 'upcoming' => 2];
    $oa = $order[$a['live_status']] ?? 3;
    $ob = $order[$b['live_status']] ?? 3;
    if ($oa !== $ob) return $oa - $ob;
    return strtotime($a['start_date']) - strtotime($b['start_date']);
});
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Register | Voting System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background-color: #2c7a7b;
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: flex-start;
            padding: 30px 20px;
            transition: background-color 0.3s ease;
        }

        body.light-theme { background-color: #2c7a7b; }
        body.dark-theme  { background-color: #1e293b; }

        .registration-container {
            background: white;
            border-radius: 24px;
            box-shadow: 0 20px 60px rgba(0, 0, 0, 0.3);
            width: 640px;
            max-width: 100%;
            overflow: hidden;
            animation: fadeInUp 0.5s ease-out;
            transition: background 0.3s ease;
        }

        body.dark-theme .registration-container { background: #1e1e2e; }

        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(30px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        .registration-header {
            background-color: #2c7a7b;
            padding: 40px 30px;
            text-align: center;
            color: white;
        }

        body.dark-theme .registration-header { background-color: #0f172a; }

        .registration-header h2 {
            font-size: 28px;
            font-weight: 700;
            margin-bottom: 10px;
        }

        .registration-header p {
            font-size: 14px;
            opacity: 0.9;
        }

        .registration-icon {
            font-size: 64px;
            margin-bottom: 15px;
        }

        .registration-form {
            padding: 35px 30px;
        }

        .form-group {
            margin-bottom: 22px;
        }

        .form-label {
            display: block;
            margin-bottom: 8px;
            font-weight: 600;
            color: #333;
            font-size: 14px;
        }

        body.dark-theme .form-label { color: #e5e7eb; }

        .form-label i {
            margin-right: 8px;
            color: #2c7a7b;
        }

        .required:after {
            content: " *";
            color: #dc2626;
        }

        .input-wrapper {
            position: relative;
        }

        .form-input,
        .form-input-file {
            width: 100%;
            padding: 14px 16px;
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            font-size: 15px;
            transition: all 0.3s ease;
            font-family: 'Inter', sans-serif;
            background: #ffffff;
            color: #1f2937;
            -webkit-text-fill-color: #1f2937;
        }

        .form-input::placeholder {
            color: #9ca3af;
            opacity: 1;
        }

        .form-input:focus,
        .form-input-file:focus {
            outline: none;
            border-color: #2c7a7b;
            box-shadow: 0 0 0 3px rgba(44, 122, 123, 0.15);
        }

        body.dark-theme .form-input,
        body.dark-theme .form-input-file {
            background: #2d2d3d;
            border-color: #3d3d4d;
            color: #f3f4f6;
            -webkit-text-fill-color: #f3f4f6;
        }

        body.dark-theme .form-input::placeholder { color: #6b7280; }

        .form-input:-webkit-autofill,
        .form-input:-webkit-autofill:hover,
        .form-input:-webkit-autofill:focus {
            -webkit-text-fill-color: #1f2937;
            -webkit-box-shadow: 0 0 0px 1000px #ffffff inset;
            transition: background-color 5000s ease-in-out 0s;
        }

        body.dark-theme .form-input:-webkit-autofill,
        body.dark-theme .form-input:-webkit-autofill:hover,
        body.dark-theme .form-input:-webkit-autofill:focus {
            -webkit-text-fill-color: #f3f4f6;
            -webkit-box-shadow: 0 0 0px 1000px #2d2d3d inset;
        }

        .form-input-file {
            padding: 10px 16px;
            background: #f9fafb;
        }

        body.dark-theme .form-input-file { background: #2d2d3d; }

        .file-hint {
            font-size: 12px;
            color: #9ca3af;
            margin-top: 6px;
        }

        body.dark-theme .file-hint { color: #6b7280; }

        .elections-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
            gap: 10px;
            margin-top: 5px;
        }

        .form-check {
            display: flex;
            align-items: center;
            padding: 12px 14px;
            background: #f9fafb;
            border-radius: 12px;
            border: 2px solid #e5e7eb;
            transition: all 0.3s;
            cursor: pointer;
        }

        body.dark-theme .form-check {
            background: #2d2d3d;
            border-color: #3d3d4d;
        }

        .form-check:hover {
            background: #f3f4f6;
            border-color: #2c7a7b;
        }

        body.dark-theme .form-check:hover {
            background: #3d3d4d;
            border-color: #2c7a7b;
        }

        .form-check-input {
            margin-right: 12px;
            width: 18px;
            height: 18px;
            cursor: pointer;
            accent-color: #2c7a7b;
        }

        .form-check-label {
            color: #374151;
            font-size: 14px;
            cursor: pointer;
            flex: 1;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 8px;
        }

        body.dark-theme .form-check-label { color: #e5e7eb; }

        .election-status {
            font-size: 11px;
            padding: 2px 8px;
            border-radius: 20px;
            white-space: nowrap;
        }

        .status-active {
            background: #d1fae5;
            color: #065f46;
        }

        body.dark-theme .status-active {
            background: #064e3b;
            color: #a7f3d0;
        }

        .status-upcoming {
            background: #fef3c7;
            color: #92400e;
        }

        body.dark-theme .status-upcoming {
            background: #78350f;
            color: #fde68a;
        }

        .register-btn {
            width: 100%;
            background-color: #2c7a7b;
            color: white;
            padding: 14px;
            border: none;
            border-radius: 12px;
            font-size: 16px;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s ease;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 10px;
            font-family: inherit;
            margin-top: 10px;
        }

        .register-btn:hover {
            background-color: #236162;
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(44, 122, 123, 0.4);
        }

        .register-btn:active { transform: translateY(0); }

        .register-btn.loading {
            opacity: 0.8;
            cursor: not-allowed;
            transform: none;
        }

        .register-btn.loading:hover {
            transform: none;
            box-shadow: none;
        }

        .register-btn .spinner {
            display: none;
            width: 20px;
            height: 20px;
            border: 2px solid rgba(255,255,255,0.3);
            border-radius: 50%;
            border-top-color: white;
            animation: spin 0.8s linear infinite;
        }

        .register-btn.loading .spinner { display: inline-block; }
        .register-btn.loading .btn-text  { display: inline-block; }

        @keyframes spin { to { transform: rotate(360deg); } }

        .error-message {
            background: #fee2e2;
            color: #dc2626;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            border-left: 4px solid #dc2626;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        body.dark-theme .error-message {
            background: #7f1d1d;
            color: #fecaca;
        }

        .error-message i { font-size: 18px; }

        .success-message {
            background: #d1fae5;
            color: #065f46;
            padding: 12px 16px;
            border-radius: 12px;
            margin-bottom: 20px;
            font-size: 14px;
            border-left: 4px solid #10b981;
            display: flex;
            align-items: center;
            gap: 10px;
        }

        body.dark-theme .success-message {
            background: #064e3b;
            color: #a7f3d0;
        }

        .success-message i { font-size: 18px; }

        .footer-links {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #e5e7eb;
            transition: border-color 0.3s ease;
        }

        body.dark-theme .footer-links { border-top-color: #3d3d4d; }

        .footer-links a {
            color: #2c7a7b;
            text-decoration: none;
            font-size: 14px;
            transition: color 0.3s;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }

        body.dark-theme .footer-links a { color: #4fd1c5; }

        .footer-links a:hover {
            color: #236162;
            text-decoration: underline;
        }

        body.dark-theme .footer-links a:hover { color: #a7f3d0; }

        .back-to-site {
            display: inline-block;
            margin-top: 15px;
            color: #9ca3af !important;
            font-size: 13px !important;
        }

        .theme-toggle-container {
            text-align: center;
            margin-top: 18px;
            padding-top: 18px;
            border-top: 1px solid #e5e7eb;
            transition: border-color 0.3s ease;
        }

        body.dark-theme .theme-toggle-container { border-top-color: #3d3d4d; }

        .theme-toggle-btn {
            background: none;
            border: 1px solid #e5e7eb;
            padding: 8px 16px;
            border-radius: 30px;
            cursor: pointer;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            color: #6b7280;
            font-family: inherit;
        }

        body.dark-theme .theme-toggle-btn {
            border-color: #3d3d4d;
            color: #9ca3af;
        }

        .theme-toggle-btn:hover {
            background: rgba(44, 122, 123, 0.1);
            border-color: #2c7a7b;
        }

        @media (max-width: 640px) {
            .registration-header { padding: 30px 20px; }
            .registration-form   { padding: 25px 20px; }
            .registration-header h2 { font-size: 24px; }
            .elections-grid { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <div class="registration-container">
        <div class="registration-header">
            <div class="registration-icon">
                <i class="fas fa-user-plus"></i>
            </div>
            <h2>Create Account</h2>
            <p>Join our voting system to participate in elections</p>
        </div>

        <div class="registration-form">
            <?php if (!empty($message)): ?>
                <div class="<?php echo $messageType === 'success' ? 'success-message' : 'error-message'; ?>">
                    <i class="fas <?php echo $messageType === 'success' ? 'fa-check-circle' : 'fa-exclamation-triangle'; ?>"></i>
                    <span><?php echo $message; ?></span>
                </div>
            <?php endif; ?>

            <form method="post" action="register.php" enctype="multipart/form-data" id="registrationForm">
                <div class="form-group">
                    <label class="form-label required" for="username">
                        <i class="fas fa-user"></i> Username
                    </label>
                    <div class="input-wrapper">
                        <input type="text" name="username" id="username" class="form-input" placeholder="Choose a username" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label required" for="name">
                        <i class="fas fa-signature"></i> Full Name
                    </label>
                    <div class="input-wrapper">
                        <input type="text" name="name" id="name" class="form-input" placeholder="Enter your full name" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label required" for="email">
                        <i class="fas fa-envelope"></i> Email Address
                    </label>
                    <div class="input-wrapper">
                        <input type="email" name="email" id="email" class="form-input" placeholder="your@email.com" required>
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label required" for="password">
                        <i class="fas fa-lock"></i> Password
                    </label>
                    <div class="input-wrapper">
                        <input type="password" name="password" id="password" class="form-input" placeholder="Create a password" required>
                    </div>
                    <div class="file-hint">Password must be at least 6 characters</div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="profile_photo">
                        <i class="fas fa-camera"></i> Profile Photo
                    </label>
                    <input type="file" name="profile_photo" id="profile_photo" class="form-input-file" accept="image/*">
                    <div class="file-hint">Optional: JPG, PNG, GIF, WEBP (Max 2MB). Uploaded to Cloudinary.</div>
                </div>

                <div class="form-group">
                    <label class="form-label required">
                        <i class="fas fa-poll"></i> Select Elections
                    </label>
                    <div class="elections-grid" id="electionsGrid">
                        <?php if (empty($activeElections)): ?>
                            <p style="color: #9ca3af; grid-column: 1/-1; text-align: center; padding: 12px;">No active elections available for registration.</p>
                        <?php else: ?>
                            <?php foreach ($activeElections as $election): ?>
                                <?php $ls = $election['live_status']; ?>
                                <div class="form-check">
                                    <input type="checkbox" name="elections[]" value="<?php echo $election['id']; ?>" id="election_<?php echo $election['id']; ?>" class="form-check-input">
                                    <label class="form-check-label" for="election_<?php echo $election['id']; ?>">
                                        <?php echo htmlspecialchars($election['title']); ?>
                                        <span class="election-status status-<?php echo htmlspecialchars($ls); ?>">
                                            <?php echo ucfirst(htmlspecialchars($ls)); ?>
                                        </span>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <button type="submit" class="register-btn" id="submitBtn">
                    <span class="spinner"></span>
                    <span class="btn-text"><i class="fas fa-user-plus"></i> Register Account</span>
                </button>

                <div class="footer-links">
                    <a href="login.php"><i class="fas fa-sign-in-alt"></i> Already have an account? Login here</a>
                    <br>
                    <a href="index.php" class="back-to-site">
                        <i class="fas fa-arrow-left"></i> Back to Voting Site
                    </a>
                </div>
            </form>

            <div class="theme-toggle-container">
                <button id="themeToggleBtn" class="theme-toggle-btn" type="button">
                    <i class="fas fa-moon"></i>
                    <span>Switch to Dark Mode</span>
                </button>
            </div>
        </div>
    </div>

    <script>
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('registrationForm');
        const submitBtn = document.getElementById('submitBtn');
        const passwordInput = document.getElementById('password');
        const electionsCheckboxes = document.querySelectorAll('input[name="elections[]"]');

        function setTheme(theme) {
            const themeBtn = document.getElementById('themeToggleBtn');
            if (theme === 'light') {
                document.body.classList.add('light-theme');
                document.body.classList.remove('dark-theme');
                localStorage.setItem('voting_theme', 'light');
                if (themeBtn) {
                    themeBtn.innerHTML = '<i class="fas fa-moon"></i> <span>Switch to Dark Mode</span>';
                }
            } else {
                document.body.classList.remove('light-theme');
                document.body.classList.add('dark-theme');
                localStorage.setItem('voting_theme', 'dark');
                if (themeBtn) {
                    themeBtn.innerHTML = '<i class="fas fa-sun"></i> <span>Switch to Light Mode</span>';
                }
            }
        }

        const savedTheme = localStorage.getItem('voting_theme') || 'light';
        setTheme(savedTheme);

        const themeToggleBtn = document.getElementById('themeToggleBtn');
        if (themeToggleBtn) {
            themeToggleBtn.addEventListener('click', function() {
                const isLight = document.body.classList.contains('light-theme');
                setTheme(isLight ? 'dark' : 'light');
            });
        }

        if (passwordInput) {
            passwordInput.addEventListener('input', function() {
                if (this.value.length > 0 && this.value.length < 6) {
                    this.style.borderColor = '#dc2626';
                } else {
                    this.style.borderColor = '';
                }
            });
        }

        if (form && submitBtn) {
            form.addEventListener('submit', function(e) {
                let atLeastOneSelected = false;
                electionsCheckboxes.forEach(checkbox => {
                    if (checkbox.checked) atLeastOneSelected = true;
                });

                if (!atLeastOneSelected) {
                    e.preventDefault();
                    alert('Please select at least one election to register for.');
                    return false;
                }

                if (passwordInput && passwordInput.value.length > 0 && passwordInput.value.length < 6) {
                    e.preventDefault();
                    alert('Password must be at least 6 characters long.');
                    return false;
                }

                submitBtn.classList.add('loading');
                submitBtn.disabled = true;

                return true;
            });
        }

        const fileInput = document.getElementById('profile_photo');
        if (fileInput) {
            fileInput.addEventListener('change', function(e) {
                const file = e.target.files[0];
                if (file) {
                    const validTypes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp'];
                    if (!validTypes.includes(file.type)) {
                        alert('Invalid file type. Only JPG, PNG, GIF, and WEBP are allowed.');
                        this.value = '';
                    } else if (file.size > 2 * 1024 * 1024) {
                        alert('File is too large. Maximum size is 2MB.');
                        this.value = '';
                    }
                }
            });
        }

        window.addEventListener('pageshow', function() {
            if (submitBtn) {
                submitBtn.classList.remove('loading');
                submitBtn.disabled = false;
            }
        });
    });
    </script>
</body>
</html>
