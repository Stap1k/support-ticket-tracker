<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

$csrfToken = ensureCsrfToken();

$statusFilter = (string)($_GET['status'] ?? '');
$priorityFilter = (string)($_GET['priority'] ?? '');
$searchQuery = trim((string)($_GET['q'] ?? ''));
$selectedId = isset($_GET['ticket']) ? (int)$_GET['ticket'] : 0;

$flashMsg = (string)($_GET['msg'] ?? '');
$flashType = (string)($_GET['type'] ?? 'success');

$dbError = null;
$categories = [];
$tickets = [];
$stats = ['total' => 0, 'open' => 0, 'in_progress' => 0, 'resolved' => 0, 'high_active' => 0];
$selectedTicket = null;
$comments = [];

try {
    $pdo = getDb();

    $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll();

    $statsRow = $pdo->query(
        "SELECT
            COUNT(*) AS total,
            SUM(status = 'open') AS open_cnt,
            SUM(status = 'in_progress') AS in_progress_cnt,
            SUM(status IN ('resolved', 'closed')) AS resolved_cnt,
            SUM(status IN ('open', 'in_progress') AND priority = 'high') AS high_active_cnt
         FROM tickets"
    )->fetch();

    if ($statsRow) {
        $stats = [
            'total' => (int)($statsRow['total'] ?? 0),
            'open' => (int)($statsRow['open_cnt'] ?? 0),
            'in_progress' => (int)($statsRow['in_progress_cnt'] ?? 0),
            'resolved' => (int)($statsRow['resolved_cnt'] ?? 0),
            'high_active' => (int)($statsRow['high_active_cnt'] ?? 0),
        ];
    }

    $where = [];
    $params = [];

    if (in_array($statusFilter, ['open', 'in_progress', 'resolved', 'closed'], true)) {
        $where[] = 't.status = :status';
        $params['status'] = $statusFilter;
    }
    if (in_array($priorityFilter, ['low', 'medium', 'high'], true)) {
        $where[] = 't.priority = :priority';
        $params['priority'] = $priorityFilter;
    }
    if ($searchQuery !== '') {
        $where[] = '(t.title LIKE :q1 OR t.client_email LIKE :q2 OR t.description LIKE :q3)';
        $like = '%' . $searchQuery . '%';
        $params['q1'] = $like;
        $params['q2'] = $like;
        $params['q3'] = $like;
    }

    $sql = 'SELECT t.id, t.title, t.client_email, t.priority, t.status, t.created_at,
                   c.name AS category_name,
                   (SELECT COUNT(*) FROM ticket_comments tc WHERE tc.ticket_id = t.id) AS comments_count
            FROM tickets t
            INNER JOIN categories c ON c.id = t.category_id';

    if ($where) {
        $sql .= ' WHERE ' . implode(' AND ', $where);
    }
    $sql .= " ORDER BY FIELD(t.status, 'open', 'in_progress', 'resolved', 'closed'),
                       FIELD(t.priority, 'high', 'medium', 'low'),
                       t.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $tickets = $stmt->fetchAll();

    if ($selectedId > 0) {
        $detailStmt = $pdo->prepare(
            'SELECT t.*, c.name AS category_name
             FROM tickets t
             INNER JOIN categories c ON c.id = t.category_id
             WHERE t.id = :id'
        );
        $detailStmt->execute(['id' => $selectedId]);
        $selectedTicket = $detailStmt->fetch() ?: null;

        if ($selectedTicket) {
            $commentStmt = $pdo->prepare(
                'SELECT id, author_name, author_role, body, created_at
                 FROM ticket_comments
                 WHERE ticket_id = :id
                 ORDER BY created_at ASC'
            );
            $commentStmt->execute(['id' => $selectedId]);
            $comments = $commentStmt->fetchAll();
        }
    }
} catch (Throwable $ex) {
    error_log('Support Tracker DB Error: ' . $ex->getMessage());
    $dbError = 'Нет подключения к MySQL. Проверь, запущен ли сервер и импортирован ли database/schema.sql.';
}

$tabUrl = static function (array $override) use ($searchQuery, $priorityFilter): string {
    $params = array_filter(array_merge([
        'q' => $searchQuery,
        'priority' => $priorityFilter,
    ], $override), static fn($v) => $v !== '' && $v !== null);

    return $params ? 'index.php?' . http_build_query($params) : 'index.php';
};
?>
<!DOCTYPE html>
<html lang="ru">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Заявки техподдержки</title>
    <link rel="stylesheet" href="assets/style.css">
</head>
<body>
    <header class="topbar">
        <div class="container topbar__inner">
            <a href="index.php" class="brand">Тикеты <span class="brand__sep">/</span> поддержка L2</a>
            <button type="button" class="btn btn--primary" id="openModalBtn">+ Новая заявка</button>
        </div>
    </header>

    <main class="container page">
        <?php if ($flashMsg !== ''): ?>
            <div class="alert alert--<?= e($flashType === 'error' ? 'error' : 'success') ?>" role="status">
                <?= e($flashMsg) ?>
            </div>
        <?php endif; ?>

        <?php if ($dbError !== null): ?>
            <div class="alert alert--error" role="alert"><?= e($dbError) ?></div>
        <?php endif; ?>

        <!-- Быстрые вкладки-фильтры вместо декоративных карточек -->
        <nav class="tabs" aria-label="Быстрый фильтр по статусу">
            <a href="<?= e($tabUrl(['status' => '', 'priority' => ''])) ?>"
               class="tab <?= $statusFilter === '' && $priorityFilter === '' ? 'is-active' : '' ?>">
                Все <span class="tab__count"><?= $stats['total'] ?></span>
            </a>
            <a href="<?= e($tabUrl(['status' => 'open'])) ?>"
               class="tab <?= $statusFilter === 'open' ? 'is-active' : '' ?>">
                Открытые <span class="tab__count"><?= $stats['open'] ?></span>
            </a>
            <a href="<?= e($tabUrl(['status' => 'in_progress'])) ?>"
               class="tab <?= $statusFilter === 'in_progress' ? 'is-active' : '' ?>">
                В работе <span class="tab__count"><?= $stats['in_progress'] ?></span>
            </a>
            <a href="<?= e($tabUrl(['status' => 'resolved'])) ?>"
               class="tab <?= $statusFilter === 'resolved' ? 'is-active' : '' ?>">
                Решённые и закрытые <span class="tab__count"><?= $stats['resolved'] ?></span>
            </a>
            <a href="<?= e($tabUrl(['status' => '', 'priority' => 'high'])) ?>"
               class="tab tab--urgent <?= $priorityFilter === 'high' && $statusFilter === '' ? 'is-active' : '' ?>">
                Срочные в работе <span class="tab__count"><?= $stats['high_active'] ?></span>
            </a>
        </nav>

        <section class="panel filters">
            <form method="get" action="index.php" class="filters__form" id="filterForm">
                <div class="field field--grow">
                    <label for="q">Поиск по теме, почте или тексту</label>
                    <input
                        type="search"
                        id="q"
                        name="q"
                        value="<?= e($searchQuery) ?>"
                        placeholder="Например: 502 или пароль"
                    >
                </div>
                <div class="field">
                    <label for="status">Статус</label>
                    <select id="status" name="status">
                        <option value="">Любой</option>
                        <?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $st): ?>
                            <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>>
                                <?= e(statusLabel($st)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="field">
                    <label for="priority">Приоритет</label>
                    <select id="priority" name="priority">
                        <option value="">Любой</option>
                        <?php foreach (['high', 'medium', 'low'] as $pr): ?>
                            <option value="<?= e($pr) ?>" <?= $priorityFilter === $pr ? 'selected' : '' ?>>
                                <?= e(priorityLabel($pr)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="filters__actions">
                    <button type="submit" class="btn btn--secondary">Найти</button>
                    <?php if ($searchQuery !== '' || $statusFilter !== '' || $priorityFilter !== ''): ?>
                        <a href="index.php" class="btn btn--ghost">Сбросить</a>
                    <?php endif; ?>
                </div>
            </form>
        </section>

        <div class="workspace <?= $selectedTicket ? 'workspace--split' : '' ?>">
            <section class="panel table-panel">
                <?php if (!$tickets): ?>
                    <p class="empty-state">Заявок по этим условиям нет.</p>
                <?php else: ?>
                    <div class="table-wrap">
                        <table class="tickets-table">
                            <thead>
                                <tr>
                                    <th>№</th>
                                    <th>Обращение</th>
                                    <th>Категория</th>
                                    <th>Приоритет</th>
                                    <th>Статус</th>
                                    <th title="Количество комментариев">Отв.</th>
                                    <th>Создана</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($tickets as $t): ?>
                                    <?php
                                    $rowUrl = 'index.php?' . http_build_query([
                                        'q' => $searchQuery,
                                        'status' => $statusFilter,
                                        'priority' => $priorityFilter,
                                        'ticket' => $t['id'],
                                    ]);
                                    ?>
                                    <tr class="<?= $selectedId === (int)$t['id'] ? 'is-selected' : '' ?>">
                                        <td class="mono muted"><?= (int)$t['id'] ?></td>
                                        <td>
                                            <a href="<?= e($rowUrl) ?>" class="ticket-link">
                                                <?= e($t['title']) ?>
                                            </a>
                                            <div class="muted small"><?= e($t['client_email']) ?></div>
                                        </td>
                                        <td class="small"><?= e($t['category_name']) ?></td>
                                        <td>
                                            <span class="tag tag--priority-<?= e($t['priority']) ?>">
                                                <?= e(priorityLabel($t['priority'])) ?>
                                            </span>
                                        </td>
                                        <td>
                                            <span class="tag tag--status-<?= e($t['status']) ?>">
                                                <?= e(statusLabel($t['status'])) ?>
                                            </span>
                                        </td>
                                        <td class="mono small"><?= (int)$t['comments_count'] ?></td>
                                        <td class="muted small nowrap"><?= e(date('d.m.y H:i', strtotime($t['created_at']))) ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <?php if ($selectedTicket): ?>
                <aside class="panel detail-panel" aria-label="Карточка заявки">
                    <div class="detail-panel__head">
                        <div>
                            <div class="mono muted small">Заявка №<?= (int)$selectedTicket['id'] ?></div>
                            <h2><?= e($selectedTicket['title']) ?></h2>
                        </div>
                        <a href="<?= e($tabUrl(['status' => $statusFilter])) ?>" class="btn btn--ghost btn--sm" aria-label="Закрыть">✕</a>
                    </div>

                    <dl class="detail-meta">
                        <div>
                            <dt>От кого</dt>
                            <dd><?= e($selectedTicket['client_email']) ?></dd>
                        </div>
                        <div>
                            <dt>Раздел</dt>
                            <dd><?= e($selectedTicket['category_name']) ?></dd>
                        </div>
                        <div>
                            <dt>Приоритет</dt>
                            <dd><?= e(priorityLabel($selectedTicket['priority'])) ?></dd>
                        </div>
                        <div>
                            <dt>Создана</dt>
                            <dd><?= e(date('d.m.Y в H:i', strtotime($selectedTicket['created_at']))) ?></dd>
                        </div>
                    </dl>

                    <p class="detail-description"><?= nl2br(e($selectedTicket['description'])) ?></p>

                    <form method="post" action="actions.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="update_status">
                        <input type="hidden" name="ticket_id" value="<?= (int)$selectedTicket['id'] ?>">
                        <label for="detailStatus">Статус</label>
                        <select id="detailStatus" name="status">
                            <?php foreach (['open', 'in_progress', 'resolved', 'closed'] as $st): ?>
                                <option value="<?= e($st) ?>" <?= $selectedTicket['status'] === $st ? 'selected' : '' ?>>
                                    <?= e(statusLabel($st)) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="submit" class="btn btn--secondary btn--sm">Обновить</button>
                    </form>

                    <hr class="divider">

                    <section class="comments">
                        <h3>Комментарии (<?= count($comments) ?>)</h3>
                        <?php if (!$comments): ?>
                            <p class="muted small">Ответов пока нет.</p>
                        <?php else: ?>
                            <ul class="comment-list">
                                <?php foreach ($comments as $c): ?>
                                    <li class="comment comment--<?= e($c['author_role']) ?>">
                                        <div class="comment__meta">
                                            <strong><?= e($c['author_name']) ?></strong>
                                            <span class="muted small"><?= e(date('d.m H:i', strtotime($c['created_at']))) ?></span>
                                        </div>
                                        <p><?= nl2br(e($c['body'])) ?></p>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php endif; ?>

                        <form method="post" action="actions.php" class="comment-form">
                            <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                            <input type="hidden" name="action" value="add_comment">
                            <input type="hidden" name="ticket_id" value="<?= (int)$selectedTicket['id'] ?>">
                            <div class="field">
                                <label for="author_name">Автор</label>
                                <input type="text" id="author_name" name="author_name" value="Поддержка L2" maxlength="80">
                            </div>
                            <div class="field">
                                <label for="body">Ответ или заметка</label>
                                <textarea id="body" name="body" rows="3" required placeholder="Что проверили, какой статус по проблеме..."></textarea>
                            </div>
                            <div class="detail-actions">
                                <button type="submit" class="btn btn--primary btn--sm">Добавить</button>
                            </div>
                        </form>
                    </section>

                    <hr class="divider">

                    <form method="post" action="actions.php" data-confirm="Удалить заявку №<?= (int)$selectedTicket['id'] ?>? Восстановить её не получится.">
                        <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                        <input type="hidden" name="action" value="delete_ticket">
                        <input type="hidden" name="ticket_id" value="<?= (int)$selectedTicket['id'] ?>">
                        <button type="submit" class="btn btn--danger btn--sm">Удалить заявку</button>
                    </form>
                </aside>
            <?php endif; ?>
        </div>
    </main>

    <footer class="container footer">
        Локальный учёт заявок · v1.0
    </footer>

    <div class="modal" id="createModal" hidden>
        <div class="modal__backdrop" data-close-modal></div>
        <div class="modal__dialog" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
            <div class="modal__head">
                <h2 id="modalTitle">Новая заявка</h2>
                <button type="button" class="btn btn--ghost btn--sm" data-close-modal aria-label="Закрыть">✕</button>
            </div>
            <form method="post" action="actions.php" id="createTicketForm" class="modal__form" novalidate>
                <input type="hidden" name="csrf_token" value="<?= e($csrfToken) ?>">
                <input type="hidden" name="action" value="create_ticket">

                <div class="field">
                    <label for="ticketTitle">Тема *</label>
                    <input type="text" id="ticketTitle" name="title" maxlength="160" required placeholder="Коротко: в чём проблема">
                </div>
                <div class="field">
                    <label for="ticketEmail">Email клиента *</label>
                    <input type="email" id="ticketEmail" name="client_email" maxlength="150" required placeholder="user@example.com">
                </div>
                <div class="form-row">
                    <div class="field">
                        <label for="ticketCategory">Раздел *</label>
                        <select id="ticketCategory" name="category_id" required>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= (int)$cat['id'] ?>"><?= e($cat['name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="field">
                        <label for="ticketPriority">Приоритет *</label>
                        <select id="ticketPriority" name="priority">
                            <option value="low">Низкий</option>
                            <option value="medium" selected>Средний</option>
                            <option value="high">Высокий</option>
                        </select>
                    </div>
                </div>
                <div class="field">
                    <label for="ticketDesc">Описание *</label>
                    <textarea id="ticketDesc" name="description" rows="4" required placeholder="Что произошло, как воспроизвести, что ожидалось..."></textarea>
                </div>
                <p class="form-error" id="formError" hidden></p>
                <div class="modal__actions">
                    <button type="button" class="btn btn--ghost" data-close-modal>Отмена</button>
                    <button type="submit" class="btn btn--primary">Сохранить</button>
                </div>
            </form>
        </div>
    </div>

    <script src="assets/app.js"></script>
</body>
</html>
