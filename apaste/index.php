<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/apaste.php';

$error = '';
$page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 2000]]);
if ($page === false) {
    http_response_code(400);
    exit('Invalid page.');
}
$page ??= 0;
$selected = (string) ($_GET['id'] ?? '');
if ($selected !== '' && !preg_match('/\A(?:[A-Za-z0-9]{6}|[0-9a-f]{24})\z/', $selected)) {
    http_response_code(400);
    exit('Invalid paste ID.');
}
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!updates_writes_enabled()) throw new RuntimeException('Dashboard writes are disabled.');
        if (!auth_verify_csrf((string) ($_POST['csrf_token'] ?? ''))) throw new RuntimeException('This form session has expired. Refresh and try again.');
        $action = (string) ($_POST['action'] ?? '');
        if ($action === 'delete') {
            $id = (string) ($_POST['id'] ?? '');
            if (!preg_match('/\A(?:[A-Za-z0-9]{6}|[0-9a-f]{24})\z/', $id)) throw new InvalidArgumentException('Invalid paste ID.');
            apaste_request('DELETE', '/pastes/' . rawurlencode($id));
            header('Location: /apaste/?deleted=1');
        } elseif ($action === 'settings') {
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
            header('Location: /apaste/?saved=1');
        } else {
            throw new InvalidArgumentException('Unknown action.');
        }
        exit;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}
$status = $settings = $list = $paste = null;
try {
    $status = apaste_request('GET', '/status');
    $settings = apaste_request('GET', '/settings');
    $list = apaste_request('GET', '/pastes?page=' . $page);
    if ($selected !== '') $paste = ['id' => $selected, 'text' => apaste_request('GET', '/pastes/' . rawurlencode($selected) . '/text', null, true)];
} catch (Throwable $exception) {
    $error = trim($error . ' ' . $exception->getMessage());
}
$e = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$csrf = auth_csrf_token();
$disabled = updates_writes_enabled() ? '' : ' disabled';
dashboard_header('aPaste', 'apaste');
?>
<section class="view active">
    <div class="section-title project-title"><span><small>PASTE.AWARNER.CO.UK</small><h1>APASTE</h1></span><a class="secondary-button" href="https://paste.awarner.co.uk" target="_blank" rel="noreferrer">Open aPaste</a></div>
    <?php if ($error !== ''): ?><div class="data-notice" role="alert"><div><strong>aPaste request failed</strong><p><?= $e($error) ?></p></div></div><?php endif; ?>
    <?php if (isset($_GET['saved']) || isset($_GET['deleted'])): ?><div class="flash success">Changes saved.</div><?php endif; ?>
    <?php if (!updates_writes_enabled()): ?><div class="data-notice">Dashboard writes are disabled. Set DASHBOARD_ALLOW_WRITES=true to make changes.</div><?php endif; ?>
    <?php if (is_array($status)): ?>
    <div class="overview-metrics">
        <article><div><small>PASTES</small><strong><?= $e(number_format((int) ($status['paste_count'] ?? 0))) ?></strong></div></article>
        <article><div><small>QUOTA BYTES</small><strong><?= $e(number_format((int) ($status['quota_bytes'] ?? 0))) ?></strong></div></article>
        <article><div><small>UPLOADS</small><strong><?= !empty($status['uploads_enabled']) ? 'Enabled' : 'Paused' ?></strong></div></article>
    </div>
    <?php endif; ?>
    <?php if (is_array($list)): ?>
    <article class="content-card overview-panel"><div class="card-heading"><h2>PASTES</h2></div><div class="overview-list">
        <?php foreach (($list['pastes'] ?? []) as $item): ?>
        <div class="overview-row"><span><a href="/apaste/?id=<?= $e(rawurlencode((string) $item['id'])) ?>"><strong><?= $e($item['id']) ?></strong></a><small><?= $e($item['size']) ?> bytes · expires <?= $e($item['expires']) ?></small></span><form method="post"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $e($item['id']) ?>"><button class="secondary-button" type="submit"<?= $disabled ?> onclick="return confirm('Permanently delete this paste?')">Delete</button></form></div>
        <?php endforeach; ?>
        <?php if (empty($list['pastes'])): ?><div class="list-message">No pastes on this page.</div><?php endif; ?>
    </div><p><?php if ($page > 0): ?><a href="/apaste/?page=<?= $page - 1 ?>">Previous</a> <?php endif; ?><?php if (!empty($list['has_next'])): ?><a href="/apaste/?page=<?= $page + 1 ?>">Next</a><?php endif; ?></p></article>
    <?php endif; ?>
    <?php if (is_array($paste)): ?><article class="content-card"><h2>PASTE <?= $e($paste['id']) ?></h2><pre style="overflow:auto;max-height:70vh;white-space:pre"><?php
        $text = $paste['text'];
        $length = strlen($text);
        for ($offset = 0; $offset < $length;) {
            $chunk = mb_strcut($text, $offset, 65536, 'UTF-8');
            echo $e($chunk);
            $offset += strlen($chunk);
        }
    ?></pre></article><?php endif; ?>
    <?php if (is_array($settings)): ?>
    <article class="content-card"><h2>BRANDING &amp; UPLOAD LIMITS</h2>
        <form method="post"><input type="hidden" name="csrf_token" value="<?= $e($csrf) ?>"><input type="hidden" name="action" value="settings">
            <div class="settings-fields">
                <label>Site name<input name="name" maxlength="80" required value="<?= $e($settings['name']) ?>"></label>
                <label>Accent colour<input name="accent" type="color" value="<?= $e($settings['accent']) ?>" required></label>
                <label class="wide">Welcome text<textarea name="welcome" maxlength="500"><?= $e($settings['welcome']) ?></textarea></label>
                <label><input type="checkbox" name="uploads_enabled"<?= !empty($settings['uploads_enabled']) ? ' checked' : '' ?>> Allow uploads</label>
                <?php foreach (['max_paste_bytes' => 'Maximum paste bytes', 'max_storage_bytes' => 'Storage quota bytes', 'max_pastes' => 'Maximum pastes', 'expiry_hours' => 'Expiry hours', 'uploads_per_minute' => 'Uploads per minute per IP'] as $key => $label): ?>
                <label><?= $e($label) ?><input type="number" name="<?= $e($key) ?>" value="<?= $e($settings[$key]) ?>" min="1" required></label>
                <?php endforeach; ?>
            </div><button class="primary-button" type="submit"<?= $disabled ?>>Save settings</button>
        </form>
    </article>
    <?php endif; ?>
</section>
<?php dashboard_footer(); ?>
