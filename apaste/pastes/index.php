<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/layout.php';
require_once dirname(__DIR__, 2) . '/includes/apaste.php';

$escape = static fn(mixed $value): string => htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$project = project_settings('apaste');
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
$error = null;
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
    try {
        if (!updates_writes_enabled()) throw new RuntimeException('Dashboard writes are disabled.');
        if (!auth_verify_csrf((string) ($_POST['csrf_token'] ?? ''))) throw new RuntimeException('This form session has expired. Refresh the page and try again.');
        if (($_POST['action'] ?? '') !== 'delete') throw new InvalidArgumentException('Unknown action.');
        $id = (string) ($_POST['id'] ?? '');
        if (!preg_match('/\A(?:[A-Za-z0-9]{6}|[0-9a-f]{24})\z/', $id)) throw new InvalidArgumentException('Invalid paste ID.');
        apaste_request('DELETE', '/pastes/' . rawurlencode($id));
        header('Location: /apaste/pastes/?page=' . $page . '&deleted=1');
        exit;
    } catch (Throwable $exception) {
        $error = $exception->getMessage();
    }
}
$list = $paste = null;
try {
    $list = apaste_request('GET', '/pastes?page=' . $page);
    if ($selected !== '') $paste = apaste_request('GET', '/pastes/' . rawurlencode($selected) . '/text', null, true);
} catch (Throwable $exception) {
    $error = trim(($error ?? '') . ' ' . $exception->getMessage());
}

dashboard_header($project['title'] . ': Pastes', 'apaste-pastes', 'apaste');
?>
<section class="view active">
    <div class="section-title project-title"><span><small><?= $escape(strtoupper($project['domain'])) ?></small><h1>PASTE MANAGEMENT</h1></span><a class="secondary-button" href="/apaste/settings/"><i data-lucide="settings"></i>Upload settings</a></div>
    <?php if (isset($_GET['deleted'])): ?><div class="flash success"><i data-lucide="circle-check"></i>Paste deleted.</div><?php endif; ?>
    <?php if ($error !== null): ?><div class="flash error" role="alert"><i data-lucide="circle-alert"></i><?= $escape($error) ?></div><?php endif; ?>
    <?php if (!updates_writes_enabled()): ?><div class="data-notice"><i data-lucide="lock-keyhole"></i><div><strong>Paste deletion is disabled</strong><p>Browsing remains available. Enable dashboard writes to delete pastes.</p></div></div><?php endif; ?>
    <article class="content-card overview-panel bucket-browser"><div class="card-heading"><div><small><?= is_array($list) ? number_format((int) $list['total']) . ' STORED' : 'UNAVAILABLE' ?></small><h2>PASTES</h2></div><i data-lucide="files"></i></div>
        <div class="bucket-list">
        <?php if (!is_array($list)): ?><div class="list-message">Paste data is unavailable.</div>
        <?php elseif (empty($list['pastes'])): ?><div class="list-message">No pastes on this page.</div>
        <?php else: foreach ($list['pastes'] as $item): ?>
            <div class="bucket-row apaste-list-row">
                <span class="bucket-file-icon"><i data-lucide="file-code-2"></i></span>
                <span class="bucket-name"><a href="?page=<?= $page ?>&amp;id=<?= $escape(rawurlencode((string) $item['id'])) ?>#paste-preview"><strong><?= $escape($item['id']) ?></strong></a><small><span class="apaste-mobile-size"><?= $escape(apaste_size((int) $item['size'])) ?> · </span>Expires <?= $escape(apaste_date((string) $item['expires'])) ?></small></span>
                <span class="bucket-size"><?= $escape(apaste_size((int) $item['size'])) ?></span>
                <div class="table-actions"><a class="icon-button" href="?page=<?= $page ?>&amp;id=<?= $escape(rawurlencode((string) $item['id'])) ?>#paste-preview" title="View" aria-label="View <?= $escape($item['id']) ?>"><i data-lucide="eye"></i></a><form method="post" onsubmit="return confirm('Permanently delete this paste?')"><input type="hidden" name="csrf_token" value="<?= $escape(auth_csrf_token()) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $escape($item['id']) ?>"><button class="icon-button delete-update" type="submit" title="Delete" aria-label="Delete <?= $escape($item['id']) ?>"<?= updates_writes_enabled() ? '' : ' disabled' ?>><i data-lucide="trash-2"></i></button></form></div>
            </div>
        <?php endforeach; endif; ?>
        </div>
        <?php if (is_array($list)): ?><div class="apaste-pagination"><span>Page <?= $page + 1 ?></span><div class="apaste-list-actions"><?php if ($page > 0): ?><a class="secondary-button" href="?page=<?= $page - 1 ?>"><i data-lucide="arrow-left"></i>Previous</a><?php endif; ?><?php if (!empty($list['has_next'])): ?><a class="secondary-button" href="?page=<?= $page + 1 ?>">Next<i data-lucide="arrow-right"></i></a><?php endif; ?></div></div><?php endif; ?>
    </article>
    <?php if (is_string($paste)): ?><article class="content-card overview-panel apaste-browser" id="paste-preview"><div class="card-heading"><div><small>PASTE CONTENT</small><h2><?= $escape($selected) ?></h2></div><a class="text-button" href="https://<?= $escape($project['domain']) ?>/<?= $escape(rawurlencode($selected)) ?>" target="_blank" rel="noreferrer">Open paste <i data-lucide="external-link"></i></a></div><pre class="apaste-paste-body"><?php
        $length = strlen($paste);
        for ($offset = 0; $offset < $length;) {
            $chunk = mb_strcut($paste, $offset, 65536, 'UTF-8');
            echo $escape($chunk);
            $offset += strlen($chunk);
        }
    ?></pre></article><?php endif; ?>
</section>
<?php dashboard_footer(); ?>
