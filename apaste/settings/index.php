<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/apaste.php';

$error = null;
$connectionError = null;
$isRemotePost = ($_POST['action'] ?? '') === 'settings';
$isConnectionPost = ($_POST['action'] ?? '') === 'connection';
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!updates_writes_enabled()) throw new RuntimeException('Dashboard writes are disabled.');
        $csrf = (string) ($_POST['csrf_token'] ?? '');
        if (!(($isRemotePost || $isConnectionPost) ? auth_verify_csrf($csrf) : updates_verify_csrf($csrf))) throw new RuntimeException('This form session has expired. Refresh the page and try again.');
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
        } elseif ($isConnectionPost) {
            apaste_save_connection($_POST);
            header('Location: /apaste/settings/?connection_saved=1#remote-management');
        } elseif (!isset($_POST['action'])) {
            project_settings_save('apaste', $_POST);
            header('Location: /apaste/settings/?saved=1');
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
        exit;
    } catch (Throwable $exception) {
        if ($isConnectionPost) $connectionError = $exception->getMessage();
        elseif ($isRemotePost) $error = $exception->getMessage();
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
$urlExternal = dashboard_environment_is_external('APASTE_API_URL');
$tokenExternal = dashboard_environment_is_external('APASTE_API_TOKEN');
$apiUrl = (string) (getenv('APASTE_API_URL') ?: 'https://paste.awarner.co.uk');
$hasToken = trim((string) (getenv('APASTE_API_TOKEN') ?: '')) !== '';
if ($isConnectionPost && $connectionError !== null && isset($_POST['api_url'])) $apiUrl = (string) $_POST['api_url'];
if ($isRemotePost && $error !== null && is_array($remote)) {
    foreach (array_keys($remote) as $key) {
        if ($key === 'uploads_enabled') $remote[$key] = isset($_POST[$key]);
        elseif (isset($_POST[$key])) $remote[$key] = (string) $_POST[$key];
    }
}

dashboard_header($project['title'] . ': Settings', 'apaste-settings', 'apaste');
render_project_settings('apaste', false, static function () use ($escape, $error, $connectionError): void {
    ?>
    <?php if (isset($_GET['remote_saved'])): ?><div class="flash success"><i data-lucide="circle-check"></i>aPaste settings saved.</div><?php endif; ?>
    <?php if ($error !== null): ?><div class="flash error" role="alert"><i data-lucide="circle-alert"></i><?= $escape($error) ?></div><?php endif; ?>
    <?php if (!updates_writes_enabled()): ?><div class="data-notice"><i data-lucide="lock-keyhole"></i><div><strong>Changes are disabled</strong><p>Enable dashboard writes to update project or aPaste settings.</p></div></div><?php endif; ?>
    <?php if (isset($_GET['connection_saved'])): ?><div class="flash success"><i data-lucide="circle-check"></i>API connection settings saved.</div><?php endif; ?>
    <?php if ($connectionError !== null): ?><div class="flash error" role="alert"><i data-lucide="circle-alert"></i><?= $escape($connectionError) ?></div><?php endif; ?>
    <?php
});
?>
<section class="view active settings-extension-list apaste-settings">
    <form method="post" id="apaste-connection-form">
        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="connection">
    </form>
    <details class="settings-accordion" id="remote-management"<?= $connectionError !== null || !$hasToken ? ' open' : '' ?>><summary><span class="settings-accordion-icon"><i data-lucide="key-round"></i></span><span><strong>Remote Management</strong><small>Server-to-server HTTPS API connection</small></span><span class="connection-state <?= $hasToken ? 'connected' : 'none' ?>"><i></i><?= $hasToken ? 'Key configured' : 'Not configured' ?></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields">
            <p class="settings-help wide">Use the same API key configured on the aPaste server. The dashboard connects over HTTPS and does not access the aPaste database directly.</p>
            <label class="wide">API URL<input form="apaste-connection-form" type="url" name="api_url" required value="<?= $escape($apiUrl) ?>" placeholder="https://paste.example.com"<?= $urlExternal ? ' disabled' : '' ?>><small><?= $urlExternal ? 'Managed by the server environment.' : 'The HTTPS origin of your aPaste server.' ?></small></label>
            <label class="wide">API key<input form="apaste-connection-form" type="password" name="api_token" autocomplete="new-password" spellcheck="false" placeholder="<?= $tokenExternal ? 'Managed by the server environment' : ($hasToken ? 'Saved - leave blank to keep it' : '64 lowercase hexadecimal characters') ?>"<?= $tokenExternal ? ' disabled' : '' ?>><small><?= $tokenExternal ? 'Update this key in the server environment.' : 'Leave blank to keep the current key. Saved keys are never displayed.' ?></small></label>
        </div><div class="settings-actions"><button class="primary-button" type="submit" form="apaste-connection-form"<?= $disabled ?><?= $urlExternal && $tokenExternal && updates_writes_enabled() ? ' disabled' : '' ?>><i data-lucide="save"></i>Save connection</button></div></div></details>
    <?php if (is_array($remote)): ?>
    <form method="post" id="apaste-remote-form">
        <input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>">
        <input type="hidden" name="action" value="settings">
    </form>
    <details class="settings-accordion" open><summary><span class="settings-accordion-icon"><i data-lucide="palette"></i></span><span><strong>Site Branding</strong><small>Public-facing name, welcome text and accent</small></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields">
            <label>Site name<input form="apaste-remote-form" name="name" maxlength="80" required value="<?= $escape($remote['name']) ?>"></label>
            <label>Accent colour<input form="apaste-remote-form" name="accent" type="color" value="<?= $escape($remote['accent']) ?>" required></label>
            <label class="wide">Welcome text<textarea form="apaste-remote-form" name="welcome" maxlength="500" rows="3"><?= $escape($remote['welcome']) ?></textarea></label>
        </div></div></details>
        <details class="settings-accordion" open><summary><span class="settings-accordion-icon"><i data-lucide="shield-check"></i></span><span><strong>Uploads and Protection</strong><small>Availability, storage, expiry and rate limits</small></span><i class="settings-chevron" data-lucide="chevron-down"></i></summary><div class="settings-accordion-body"><div class="settings-fields">
            <label class="wide apaste-toggle"><input form="apaste-remote-form" type="checkbox" name="uploads_enabled"<?= !empty($remote['uploads_enabled']) ? ' checked' : '' ?>> Allow web and netcat uploads</label>
            <?php foreach (['max_paste_bytes' => 'Maximum paste bytes', 'max_storage_bytes' => 'Storage quota bytes', 'max_pastes' => 'Maximum pastes', 'expiry_hours' => 'Expiry hours', 'uploads_per_minute' => 'Uploads per minute per IP'] as $key => $label): ?>
            <label><?= $escape($label) ?><input form="apaste-remote-form" type="number" name="<?= $escape($key) ?>" value="<?= $escape($remote[$key]) ?>" min="1" required></label>
            <?php endforeach; ?>
        </div></div></details>
    <?php endif; ?>
    <div class="settings-page-actions">
        <button class="primary-button" type="submit" form="project-settings-form"<?= $disabled ?>><i data-lucide="save"></i>Save project settings</button>
        <?php if (is_array($remote)): ?><button class="primary-button" type="submit" form="apaste-remote-form"<?= $disabled ?>><i data-lucide="save"></i>Save aPaste settings</button><?php endif; ?>
    </div>
</section>
<?php dashboard_footer(); ?>
