<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/apaste.php';

$error = null;
$isRemotePost = ($_POST['action'] ?? '') === 'settings';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!updates_writes_enabled()) throw new RuntimeException('Dashboard writes are disabled.');
        $csrf = (string) ($_POST['csrf_token'] ?? '');
        if (!($isRemotePost ? auth_verify_csrf($csrf) : updates_verify_csrf($csrf))) throw new RuntimeException('This form session has expired. Refresh the page and try again.');
        if ($isRemotePost) {
            $data = [
                'name' => (string) ($_POST['name'] ?? ''),
                'welcome' => (string) ($_POST['welcome'] ?? ''),
                'accent' => (string) ($_POST['accent'] ?? ''),
                'uploads_enabled' => isset($_POST['uploads_enabled']),
            ];
            foreach (['max_paste_bytes', 'max_storage_bytes', 'max_pastes', 'expiry_hours', 'uploads_per_minute'] as $key) {
                $number = filter_var($_POST[$key] ?? null, FILTER_VALIDATE_INT);
                if ($number === false || $number === null) throw new InvalidArgumentException('Invalid number: ' . $key);
                $data[$key] = $number;
            }
            apaste_request('PUT', '/settings', $data);
            header('Location: /apaste/settings/?remote_saved=1');
        } elseif (!isset($_POST['action'])) {
            project_settings_save('apaste', $_POST);
            header('Location: /apaste/settings/?saved=1');
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
        exit;
    } catch (Throwable $exception) {
        if ($isRemotePost) $error = $exception->getMessage();
        else $GLOBALS['project_settings_error'] = $exception->getMessage();
    }
}

$remote = null;
try {
    $remote = apaste_request('GET', '/settings');
} catch (Throwable $exception) {
    $error = trim(($error ?? '') . ' ' . $exception->getMessage());
}
$project = project_settings('apaste');
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$disabled = updates_writes_enabled() ? '' : ' disabled';
if ($isRemotePost && $error !== null && is_array($remote)) {
    foreach (array_keys($remote) as $key) {
        if ($key === 'uploads_enabled') $remote[$key] = isset($_POST[$key]);
        elseif (isset($_POST[$key])) $remote[$key] = (string) $_POST[$key];
    }
}

dashboard_header($project['title'] . ': Settings', 'apaste-settings', 'apaste');
render_project_settings('apaste');
?>
<section class="view active apaste-settings">
    <?php if (isset($_GET['remote_saved'])): ?><div class="flash success"><i data-lucide="circle-check"></i>aPaste settings saved.</div><?php endif; ?>
    <?php if ($error !== null): ?><div class="flash error" role="alert"><i data-lucide="circle-alert"></i><?= $escape($error) ?></div><?php endif; ?>
    <?php if (!updates_writes_enabled()): ?><div class="data-notice"><i data-lucide="lock-keyhole"></i><div><strong>Changes are disabled</strong><p>Enable dashboard writes to update project or aPaste settings.</p></div></div><?php endif; ?>
    <details class="settings-accordion"><summary><span class="settings-accordion-icon"><i data-lucide="link"></i></span><span><strong>Remote Management</strong><small>Server-to-server HTTPS API connection</small></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields"><p class="settings-help wide">Configure <code>APASTE_API_URL</code> and <code>APASTE_API_TOKEN</code> in the dashboard server's protected environment. The API token is never sent to your browser. The dashboard does not connect directly to the aPaste database.</p></div></div></details>
    <?php if (is_array($remote)): ?>
    <form method="post" class="apaste-settings">
        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="settings">
        <details class="settings-accordion" open><summary><span class="settings-accordion-icon"><i data-lucide="palette"></i></span><span><strong>Site Branding</strong><small>Public-facing name, welcome text and accent</small></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields">
            <label>Site name<input name="name" maxlength="80" required value="<?= $escape($remote['name']) ?>"></label>
            <label>Accent colour<input name="accent" type="color" value="<?= $escape($remote['accent']) ?>" required></label>
            <label class="wide">Welcome text<textarea name="welcome" maxlength="500" rows="3"><?= $escape($remote['welcome']) ?></textarea></label>
        </div></div></details>
        <details class="settings-accordion" open><summary><span class="settings-accordion-icon"><i data-lucide="shield-check"></i></span><span><strong>Uploads and Protection</strong><small>Availability, storage, expiry and rate limits</small></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields">
            <label class="wide apaste-toggle"><input type="checkbox" name="uploads_enabled"<?= !empty($remote['uploads_enabled']) ? ' checked' : '' ?>> Allow web and netcat uploads</label>
            <?php foreach (['max_paste_bytes' => 'Maximum paste bytes', 'max_storage_bytes' => 'Storage quota bytes', 'max_pastes' => 'Maximum pastes', 'expiry_hours' => 'Expiry hours', 'uploads_per_minute' => 'Uploads per minute per IP'] as $key => $label): ?>
            <label><?= $escape($label) ?><input type="number" name="<?= $escape($key) ?>" value="<?= $escape($remote[$key]) ?>" min="1" required></label>
            <?php endforeach; ?>
        </div></div></details>
        <div class="apaste-settings-actions"><button class="primary-button" type="submit"<?= $disabled ?>><i data-lucide="save"></i>Save aPaste settings</button></div>
    </form>
    <?php endif; ?>
</section>
<?php dashboard_footer(); ?>
