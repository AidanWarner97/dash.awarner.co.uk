<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/layout.php';
require_once dirname(__DIR__) . '/includes/apaste.php';

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    $target = match ($_POST['action'] ?? '') {
        'delete' => '/apaste/pastes/',
        'settings' => '/apaste/settings/',
        default => null,
    };
    if ($target === null) {
        http_response_code(400);
        exit('Unknown action.');
    }
    header('Location: ' . $target, true, 307);
    exit;
}

if (isset($_GET['saved'])) {
    header('Location: /apaste/settings/?remote_saved=1', true, 302);
    exit;
}

if (isset($_GET['id']) || isset($_GET['page']) || isset($_GET['deleted'])) {
    $query = http_build_query(array_intersect_key($_GET, ['id' => true, 'page' => true, 'deleted' => true]));
    header('Location: /apaste/pastes/?' . $query, true, 302);
    exit;
}

$project = project_settings('apaste');
$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$status = $settings = $list = null;
$error = null;
try {
    $status = apaste_request('GET', '/status');
    $settings = apaste_request('GET', '/settings');
    $list = apaste_request('GET', '/pastes?page=0');
} catch (Throwable $exception) {
    $error = $exception->getMessage();
}

dashboard_header($project['title'] . ': Overview', 'apaste-overview', 'apaste');
?>
<section class="view active">
    <div class="section-title project-title">
        <span><small><?= $escape(strtoupper($project['domain'])) ?></small><h1>PROJECT OVERVIEW</h1></span>
        <div class="title-actions"><a class="secondary-button" href="/apaste/pastes/"><i data-lucide="files"></i>Manage pastes</a><a class="primary-button" href="https://<?= $escape($project['domain']) ?>" target="_blank" rel="noreferrer"><i data-lucide="external-link"></i>Visit site</a></div>
    </div>
    <?php if ($error !== null): ?><div class="data-notice" role="alert"><i data-lucide="circle-alert"></i><div><strong>aPaste data is unavailable</strong><p><?= $escape($error) ?></p></div></div><?php endif; ?>
    <div class="overview-metrics" aria-label="aPaste summary">
        <article><span class="summary-icon"><i data-lucide="files"></i></span><div><small>STORED PASTES</small><strong><?= is_array($status) ? number_format((int) $status['paste_count']) : '—' ?></strong><p>Including pending expiry cleanup</p></div></article>
        <article><span class="summary-icon"><i data-lucide="hard-drive"></i></span><div><small>QUOTA USED</small><strong><?= is_array($status) ? $escape(apaste_size((int) $status['quota_bytes'])) : '—' ?></strong><p>Encoded paste equivalent</p></div></article>
        <article><span class="summary-icon"><i data-lucide="upload"></i></span><div><small>UPLOADS</small><strong><?= is_array($status) ? (!empty($status['uploads_enabled']) ? 'Enabled' : 'Paused') : '—' ?></strong><p>Web and netcat</p></div></article>
        <article><span class="summary-icon"><i data-lucide="timer"></i></span><div><small>EXPIRY</small><strong><?= is_array($settings) ? $escape((string) $settings['expiry_hours']) . ' h' : '—' ?></strong><p>For new pastes</p></div></article>
    </div>
    <div class="tilegen-grid">
        <article class="content-card overview-panel"><div class="card-heading"><div><small>NEWEST FIRST</small><h2>RECENT PASTES</h2></div><a class="text-button" href="/apaste/pastes/">View all <i data-lucide="arrow-right"></i></a></div><div class="overview-list">
            <?php if (!is_array($list)): ?><div class="list-message">Paste data is unavailable.</div>
            <?php elseif (empty($list['pastes'])): ?><div class="list-message">No pastes stored yet.</div>
            <?php else: foreach (array_slice($list['pastes'], 0, 5) as $item): ?><div class="overview-row"><span><a class="apaste-list-link" href="/apaste/pastes/?id=<?= $escape(rawurlencode((string) $item['id'])) ?>"><strong><?= $escape($item['id']) ?></strong></a><small>Created <?= $escape(apaste_date((string) $item['created'])) ?></small></span><span class="row-meta"><?= $escape(apaste_size((int) $item['size'])) ?></span></div><?php endforeach; endif; ?>
        </div></article>
        <article class="content-card overview-panel"><div class="card-heading"><div><small>APPLICATION</small><h2>SERVICE CONTROLS</h2></div><i data-lucide="server-cog"></i></div><div class="overview-list evolution-services">
            <a class="overview-row" href="/apaste/pastes/"><span><strong>Paste management</strong><small>Browse, inspect and remove pastes</small></span><i data-lucide="chevron-right"></i></a>
            <a class="overview-row" href="/apaste/settings/"><span><strong>Branding and limits</strong><small>Control uploads and site appearance</small></span><i data-lucide="chevron-right"></i></a>
            <a class="overview-row" href="https://<?= $escape($project['domain']) ?>/admin" target="_blank" rel="noreferrer"><span><strong>aPaste admin</strong><small>Open the application's own admin portal</small></span><i data-lucide="external-link"></i></a>
        </div></article>
    </div>
</section>
<?php dashboard_footer(); ?>
