<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth.php';
require_role(['admin']);
$pdo = db();
$accountId = (int)$_SESSION['user_id'];

function account_fail(string $message): never
{
    flash('error', $message);
    redirect('/Semester%20Project/admin/account.php');
}

function account_post_value(string $key): ?string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? $value : null;
}

function account_store_profile_picture(array $file): string
{
    if (!isset($file['error'], $file['tmp_name'], $file['size']) || !is_int($file['error']) || !is_string($file['tmp_name']) || !is_int($file['size'])) {
        throw new InvalidArgumentException('The uploaded image data is invalid.');
    }
    if ($file['error'] !== UPLOAD_ERR_OK) {
        throw new InvalidArgumentException('Choose a valid image file to upload.');
    }
    if (!is_uploaded_file($file['tmp_name'])) {
        throw new InvalidArgumentException('The uploaded image could not be verified.');
    }
    if ($file['size'] < 1 || $file['size'] > 5 * 1024 * 1024) {
        throw new InvalidArgumentException('Profile pictures must be no larger than 5 MB.');
    }

    $mimeDetector = new finfo(FILEINFO_MIME_TYPE);
    $mime = $mimeDetector->file($file['tmp_name']);
    $extensions = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_string($mime) || !isset($extensions[$mime])) {
        throw new InvalidArgumentException('Use a JPG, PNG, or WebP image.');
    }
    $image = getimagesize($file['tmp_name']);
    if ($image === false || $image[0] < 1 || $image[1] < 1 || $image[0] > 8000 || $image[1] > 8000 || $image[0] * $image[1] > 30000000) {
        throw new InvalidArgumentException('The image is invalid or its dimensions are too large.');
    }

    $filename = bin2hex(random_bytes(16)) . '.' . $extensions[$mime];
    $directory = __DIR__ . '/../uploads/profiles';
    if (!is_dir($directory) || !move_uploaded_file($file['tmp_name'], $directory . DIRECTORY_SEPARATOR . $filename)) {
        throw new RuntimeException('The profile picture could not be saved.');
    }
    return $filename;
}

function account_delete_profile_picture(string $filename): void
{
    if (preg_match('/^[a-f0-9]{32}\.(jpg|png|webp)$/', $filename) !== 1) {
        return;
    }
    $path = __DIR__ . '/../uploads/profiles/' . $filename;
    if (is_file($path) && !unlink($path)) {
        error_log('MediCare could not remove a retired profile picture.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf()) {
        http_response_code(400);
        exit('Invalid CSRF token.');
    }

    $action = account_post_value('action');
    if ($action === null) {
        http_response_code(400);
        exit('Invalid account action.');
    }
    if ($action === 'profile') {
        $nameValue = account_post_value('name');
        $usernameValue = account_post_value('username');
        $emailValue = account_post_value('email');
        $phoneValue = account_post_value('phone');
        $removePictureValue = account_post_value('remove_picture');
        if ($nameValue === null || $usernameValue === null || $emailValue === null || $phoneValue === null || $removePictureValue === null || !in_array($removePictureValue, ['', '1'], true)) {
            account_fail('Enter valid profile details.');
        }
        $name = trim($nameValue);
        $username = trim($usernameValue);
        $email = trim($emailValue);
        $phone = trim($phoneValue);
        $removePicture = $removePictureValue === '1';
        $uploadedFile = $_FILES['profile_picture'] ?? null;
        $newPicture = null;
        if ($uploadedFile !== null && (!is_array($uploadedFile) || !isset($uploadedFile['error'], $uploadedFile['tmp_name'], $uploadedFile['size']) || !is_int($uploadedFile['error']) || !is_string($uploadedFile['tmp_name']) || !is_int($uploadedFile['size']))) {
            account_fail('The uploaded image data is invalid.');
        }

        if ($name === '' || strlen($name) > 400 || preg_match('/^.{1,100}$/us', $name) !== 1) {
            account_fail('Enter a name between 1 and 100 characters.');
        }
        if (preg_match('/^[A-Za-z0-9._-]{3,32}$/', $username) !== 1) {
            account_fail('Usernames must be 3–32 characters and may contain letters, numbers, dots, underscores, or hyphens.');
        }
        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 150) {
            account_fail('Enter a valid email address (maximum 150 characters).');
        }
        if (strlen($phone) > 30 || ($phone !== '' && preg_match('/^[0-9+().\-\s]+$/', $phone) !== 1)) {
            account_fail('Enter a valid phone number (maximum 30 characters).');
        }
        if ($removePicture && $uploadedFile && (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            account_fail('Choose either a new profile picture or removal, not both.');
        }

        $unique = $pdo->prepare('SELECT username, email FROM users WHERE id <> ? AND (username = ? OR email = ?)');
        $unique->execute([$accountId, $username, $email]);
        foreach ($unique->fetchAll() as $existing) {
            if (strcasecmp((string)$existing['username'], $username) === 0) {
                account_fail('That username is already in use.');
            }
            if (strcasecmp((string)$existing['email'], $email) === 0) {
                account_fail('That email address is already in use.');
            }
        }

        $currentQuery = $pdo->prepare('SELECT profile_picture FROM users WHERE id = ?');
        $currentQuery->execute([$accountId]);
        $oldPicture = (string)($currentQuery->fetchColumn() ?: '');
        $picture = $oldPicture !== '' ? $oldPicture : null;

        try {
            if ($uploadedFile && (int)($uploadedFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $newPicture = account_store_profile_picture($uploadedFile);
                $picture = $newPicture;
            } elseif ($removePicture) {
                $picture = null;
            }

            $pdo->beginTransaction();
            $update = $pdo->prepare('UPDATE users SET name = ?, username = ?, email = ?, phone = ?, profile_picture = ? WHERE id = ?');
            $update->execute([$name, $username, $email, $phone !== '' ? $phone : null, $picture, $accountId]);
            audit($pdo, 'account_profile_update', 'Updated own account profile', $accountId);
            $pdo->commit();

            $_SESSION['name'] = $name;
            $_SESSION['profile_picture'] = $picture;
            session_regenerate_id(true);
            if ($oldPicture !== '' && $oldPicture !== $picture) {
                account_delete_profile_picture($oldPicture);
            }
            flash('success', 'Your profile has been updated.');
            redirect('/Semester%20Project/admin/account.php');
        } catch (InvalidArgumentException $e) {
            if ($newPicture !== null) {
                account_delete_profile_picture($newPicture);
            }
            account_fail($e->getMessage());
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newPicture !== null) {
                account_delete_profile_picture($newPicture);
            }
            if ($e->getCode() === '23000') {
                account_fail('That username or email address is already in use.');
            }
            error_log('MediCare account profile update failed: ' . $e->getMessage());
            account_fail('Your profile could not be saved. Please try again.');
        } catch (RuntimeException $e) {
            if ($newPicture !== null) {
                account_delete_profile_picture($newPicture);
            }
            account_fail($e->getMessage());
        }
    } elseif ($action === 'password') {
        $currentPassword = account_post_value('current_password');
        $newPassword = account_post_value('new_password');
        $confirmPassword = account_post_value('confirm_password');
        if ($currentPassword === null || $newPassword === null || $confirmPassword === null) {
            account_fail('Enter valid password fields.');
        }
        $passwordQuery = $pdo->prepare('SELECT password_hash FROM users WHERE id = ?');
        $passwordQuery->execute([$accountId]);
        $passwordHash = (string)$passwordQuery->fetchColumn();

        if (!password_verify($currentPassword, $passwordHash)) {
            account_fail('The current password is incorrect.');
        }
        if (strlen($newPassword) < 8 || strlen($newPassword) > 72) {
            account_fail('Use a new password between 8 and 72 bytes.');
        }
        if (!hash_equals($newPassword, $confirmPassword)) {
            account_fail('The new password and confirmation do not match.');
        }
        if (password_verify($newPassword, $passwordHash)) {
            account_fail('Choose a password different from your current password.');
        }

        try {
            $pdo->beginTransaction();
            $update = $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?');
            $update->execute([password_hash($newPassword, PASSWORD_DEFAULT), $accountId]);
            audit($pdo, 'account_password_update', 'Changed own account password', $accountId);
            $pdo->commit();
            session_regenerate_id(true);
            flash('success', 'Your password has been changed. This browser session remains signed in; other sessions cannot be individually revoked in the current system.');
            redirect('/Semester%20Project/admin/account.php');
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('MediCare account password update failed: ' . $e->getMessage());
            account_fail('Your password could not be changed. Please try again.');
        }
    } else {
        http_response_code(400);
        exit('Invalid account action.');
    }
}

$profileQuery = $pdo->prepare('SELECT id, name, username, email, phone, profile_picture, role, is_active, created_at FROM users WHERE id = ?');
$profileQuery->execute([$accountId]);
$profile = $profileQuery->fetch();
if (!$profile || $profile['role'] !== 'admin') {
    $_SESSION = [];
    redirect('/Semester%20Project/login.php');
}

$loginQuery = $pdo->prepare("SELECT created_at FROM audit_logs WHERE user_id = ? AND action = 'login' ORDER BY created_at DESC, id DESC LIMIT 1");
$loginQuery->execute([$accountId]);
$lastLogin = $loginQuery->fetchColumn();
$passwordChangeQuery = $pdo->prepare("SELECT created_at FROM audit_logs WHERE user_id = ? AND action = 'account_password_update' ORDER BY created_at DESC, id DESC LIMIT 1");
$passwordChangeQuery->execute([$accountId]);
$lastPasswordChange = $passwordChangeQuery->fetchColumn();
$activityQuery = $pdo->prepare('SELECT action, description, created_at FROM audit_logs WHERE user_id = ? ORDER BY created_at DESC, id DESC LIMIT 8');
$activityQuery->execute([$accountId]);
$activity = $activityQuery->fetchAll();

function account_format_date($value): string
{
    if (!$value) {
        return 'Not recorded';
    }
    $timestamp = strtotime((string)$value);
    return $timestamp === false ? 'Not recorded' : date('M j, Y g:i A', $timestamp);
}

require_once __DIR__ . '/../includes/layout.php';
render_header('My Account');
$pictureUrl = !empty($profile['profile_picture'])
    ? '/Semester%20Project/uploads/profiles/' . rawurlencode((string)$profile['profile_picture'])
    : '';
?>
<div class="page-heading">
    <div><p class="eyebrow">Administration</p><h1>My Account</h1></div>
    <a class="btn btn-outline-secondary" href="/Semester%20Project/index.php"><i class="fa-solid fa-arrow-left me-2"></i>Back to dashboard</a>
</div>
<?php if ($message = flash('success')): ?><div class="alert alert-success"><?= e($message) ?></div><?php endif; ?>
<?php if ($message = flash('error')): ?><div class="alert alert-danger"><?= e($message) ?></div><?php endif; ?>

<div class="account-grid">
    <div class="account-stack">
        <section class="panel account-card">
            <h2>Personal Information</h2>
            <p class="section-hint">Update your own profile details. Role, status, and account dates are managed by the system.</p>
            <div class="account-profile">
                <?php if ($pictureUrl !== ''): ?>
                    <img class="account-avatar" id="profilePicturePreview" src="<?= e($pictureUrl) ?>" data-original-src="<?= e($pictureUrl) ?>" alt="Profile picture">
                <?php else: ?>
                    <span class="account-avatar" id="profilePictureInitials"><?= e(strtoupper(substr((string)$profile['name'], 0, 1))) ?></span>
                    <img class="account-avatar d-none" id="profilePicturePreview" src="" data-original-src="" alt="Profile picture preview">
                <?php endif; ?>
                <div><strong><?= e($profile['name']) ?></strong><div class="text-muted small"><?= e($profile['email']) ?></div></div>
            </div>
            <form method="post" enctype="multipart/form-data" id="accountProfileForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="profile">
                <div class="row g-3">
                    <div class="col-md-6"><label class="form-label" for="accountName">Full Name</label><input class="form-control" id="accountName" name="name" maxlength="100" value="<?= e($profile['name']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="accountUsername">Username</label><input class="form-control" id="accountUsername" name="username" minlength="3" maxlength="32" pattern="[A-Za-z0-9._\-]+" value="<?= e($profile['username'] ?? '') ?>" required><div class="form-text">3–32 letters, numbers, dots, underscores, or hyphens.</div></div>
                    <div class="col-md-6"><label class="form-label" for="accountEmail">Email Address</label><input class="form-control" id="accountEmail" type="email" name="email" maxlength="150" value="<?= e($profile['email']) ?>" required></div>
                    <div class="col-md-6"><label class="form-label" for="accountPhone">Phone Number</label><input class="form-control" id="accountPhone" name="phone" maxlength="30" value="<?= e($profile['phone'] ?? '') ?>" autocomplete="tel"></div>
                    <div class="col-12"><label class="form-label" for="profilePicture">Profile Picture</label><input class="form-control account-picture-input" id="profilePicture" name="profile_picture" type="file" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp"><div class="form-text">JPG, PNG, or WebP; maximum 5 MB.</div></div>
                    <?php if (!empty($profile['profile_picture'])): ?>
                    <div class="col-12"><label class="form-check"><input class="form-check-input" type="checkbox" name="remove_picture" value="1" data-confirm="Remove your current profile picture?"><span class="form-check-label">Remove profile picture and use initials</span></label></div>
                    <?php endif; ?>
                </div>
                <div class="d-flex gap-2 mt-4"><button class="btn btn-primary" type="submit"><i class="fa-solid fa-floppy-disk me-2"></i>Save Changes</button><button class="btn btn-outline-secondary" type="reset">Cancel</button></div>
            </form>
        </section>

        <section class="panel account-card">
            <h2>Change Password</h2>
            <p class="section-hint">Verify your current password to set a new one. Use at least 8 characters.</p>
            <form method="post" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="password">
                <div class="row g-3">
                    <div class="col-md-4"><label class="form-label" for="currentPassword">Current Password</label><div class="account-password-input"><input class="form-control" id="currentPassword" name="current_password" type="password" autocomplete="current-password" required><button class="account-password-toggle" type="button" data-password-target="currentPassword" aria-label="Show current password"><i class="fa-regular fa-eye"></i></button></div></div>
                    <div class="col-md-4"><label class="form-label" for="newPassword">New Password</label><div class="account-password-input"><input class="form-control" id="newPassword" name="new_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required><button class="account-password-toggle" type="button" data-password-target="newPassword" aria-label="Show new password"><i class="fa-regular fa-eye"></i></button></div></div>
                    <div class="col-md-4"><label class="form-label" for="confirmPassword">Confirm New Password</label><div class="account-password-input"><input class="form-control" id="confirmPassword" name="confirm_password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required><button class="account-password-toggle" type="button" data-password-target="confirmPassword" aria-label="Show password confirmation"><i class="fa-regular fa-eye"></i></button></div></div>
                </div>
                <div class="d-flex gap-2 mt-4"><button class="btn btn-primary" type="submit" data-confirm="Change your MediCare account password?"><i class="fa-solid fa-key me-2"></i>Update Password</button><button class="btn btn-outline-secondary" type="reset">Cancel</button></div>
            </form>
        </section>
    </div>

    <div class="account-stack">
        <section class="panel account-card">
            <h2>Account Security</h2>
            <p class="section-hint">Security details come from your account record and audit history.</p>
            <div class="account-meta">
                <div class="account-meta-row"><span>Role</span><strong><?= e(ucfirst((string)$profile['role'])) ?></strong></div>
                <div class="account-meta-row"><span>Status</span><strong><?= (int)$profile['is_active'] === 1 ? 'Active' : 'Inactive' ?></strong></div>
                <div class="account-meta-row"><span>Account created</span><strong><?= e(account_format_date($profile['created_at'])) ?></strong></div>
                <div class="account-meta-row"><span>Last login</span><strong><?= e(account_format_date($lastLogin)) ?></strong></div>
                <div class="account-meta-row"><span>Last password change</span><strong><?= e(account_format_date($lastPasswordChange)) ?></strong></div>
                <div class="account-meta-row"><span>Current browser session</span><strong>Active</strong></div>
                <div class="account-meta-row"><span>Other sessions</span><strong>Session tracking is not available</strong></div>
            </div>
        </section>

        <section class="panel account-card">
            <h2>Recent Account Activity</h2>
            <p class="section-hint">Recent events recorded for your account.</p>
            <?php if ($activity): ?>
                <ul class="account-activity">
                    <?php foreach ($activity as $item): ?>
                        <li><strong><?= e(ucwords(str_replace(['_', '-'], ' ', (string)$item['action']))) ?></strong><span><?= e($item['description'] ?: 'Account event') ?> · <?= e(account_format_date($item['created_at'])) ?></span></li>
                    <?php endforeach; ?>
                </ul>
            <?php else: ?>
                <p class="text-muted small mb-0">No account activity has been recorded yet.</p>
            <?php endif; ?>
        </section>

        <section class="panel account-card">
            <h2>Account Preferences</h2>
            <p class="section-hint mb-0">Personal notification, email, and appearance preferences are not currently supported. This page does not change global pharmacy settings.</p>
        </section>
    </div>
</div>
<script>
let profilePreviewUrl = '';
const profilePictureInput = document.getElementById('profilePicture');
const profilePreview = document.getElementById('profilePicturePreview');
const profileInitials = document.getElementById('profilePictureInitials');
profilePictureInput?.addEventListener('change', event => {
    const file = event.target.files && event.target.files[0];
    if (!file) return;
    if (profilePreviewUrl) URL.revokeObjectURL(profilePreviewUrl);
    profilePreviewUrl = URL.createObjectURL(file);
    profilePreview.src = profilePreviewUrl;
    profilePreview.classList.remove('d-none');
    profileInitials?.classList.add('d-none');
});
document.getElementById('accountProfileForm')?.addEventListener('reset', () => setTimeout(() => {
    if (profilePreviewUrl) URL.revokeObjectURL(profilePreviewUrl);
    profilePreviewUrl = '';
    profilePreview.src = profilePreview.dataset.originalSrc;
    const hasOriginalPicture = profilePreview.dataset.originalSrc !== '';
    profilePreview.classList.toggle('d-none', !hasOriginalPicture);
    profileInitials?.classList.toggle('d-none', hasOriginalPicture);
}, 0));
document.querySelectorAll('[data-password-target]').forEach(button => button.addEventListener('click', () => {
    const input = document.getElementById(button.dataset.passwordTarget);
    const visible = input.type === 'password';
    input.type = visible ? 'text' : 'password';
    button.setAttribute('aria-label', visible ? 'Hide password' : 'Show password');
    button.innerHTML = visible ? '<i class="fa-regular fa-eye-slash"></i>' : '<i class="fa-regular fa-eye"></i>';
}));
</script>
<?php render_footer(); ?>
