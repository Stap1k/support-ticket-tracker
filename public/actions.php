<?php

declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirectWithMessage('Недопустимый метод запроса.', 'error');
}

if (!verifyCsrfToken($_POST['csrf_token'] ?? null)) {
    redirectWithMessage('Сессия устарела. Обновите страницу и повторите действие.', 'error');
}

$action = $_POST['action'] ?? '';

try {
    $pdo = getDb();

    switch ($action) {
        case 'create_ticket': {
            $title = trim((string)($_POST['title'] ?? ''));
            $description = trim((string)($_POST['description'] ?? ''));
            $email = trim((string)($_POST['client_email'] ?? ''));
            $categoryId = (int)($_POST['category_id'] ?? 0);
            $priority = (string)($_POST['priority'] ?? 'medium');

            $allowedPriorities = ['low', 'medium', 'high'];

            if ($title === '' || mb_strlen($title) < 4) {
                redirectWithMessage('Тема тикета должна содержать минимум 4 символа.', 'error');
            }
            if ($description === '' || mb_strlen($description) < 10) {
                redirectWithMessage('Опишите проблему подробнее (минимум 10 символов).', 'error');
            }
            if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                redirectWithMessage('Укажите корректный email клиента.', 'error');
            }
            if ($categoryId <= 0 || !in_array($priority, $allowedPriorities, true)) {
                redirectWithMessage('Проверьте категорию и приоритет обращения.', 'error');
            }

            $stmt = $pdo->prepare(
                'INSERT INTO tickets (title, description, client_email, category_id, priority, status)
                 VALUES (:title, :description, :email, :category_id, :priority, :status)'
            );
            $stmt->execute([
                'title' => mb_substr($title, 0, 160),
                'description' => $description,
                'email' => mb_substr($email, 0, 150),
                'category_id' => $categoryId,
                'priority' => $priority,
                'status' => 'open',
            ]);

            $newId = (int)$pdo->lastInsertId();
            redirectWithMessage("Тикет #{$newId} успешно создан.", 'success');
        }

        case 'update_status': {
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            $status = (string)($_POST['status'] ?? '');
            $allowedStatuses = ['open', 'in_progress', 'resolved', 'closed'];

            if ($ticketId <= 0 || !in_array($status, $allowedStatuses, true)) {
                redirectWithMessage('Некорректный статус или ID тикета.', 'error');
            }

            $stmt = $pdo->prepare('UPDATE tickets SET status = :status WHERE id = :id');
            $stmt->execute(['status' => $status, 'id' => $ticketId]);

            redirectWithMessage("Статус тикета #{$ticketId} обновлён.", 'success', ['ticket' => $ticketId]);
        }

        case 'add_comment': {
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            $authorName = trim((string)($_POST['author_name'] ?? 'Поддержка L2'));
            $authorRole = (string)($_POST['author_role'] ?? 'support');
            $body = trim((string)($_POST['body'] ?? ''));

            $allowedRoles = ['support', 'client'];
            if ($ticketId <= 0 || $body === '' || !in_array($authorRole, $allowedRoles, true)) {
                redirectWithMessage('Введите текст комментария.', 'error', ['ticket' => $ticketId]);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO ticket_comments (ticket_id, author_name, author_role, body)
                 VALUES (:ticket_id, :author_name, :author_role, :body)'
            );
            $stmt->execute([
                'ticket_id' => $ticketId,
                'author_name' => mb_substr($authorName ?: 'Поддержка L2', 0, 80),
                'author_role' => $authorRole,
                'body' => $body,
            ]);

            redirectWithMessage('Комментарий добавлен.', 'success', ['ticket' => $ticketId]);
        }

        case 'delete_ticket': {
            $ticketId = (int)($_POST['ticket_id'] ?? 0);
            if ($ticketId <= 0) {
                redirectWithMessage('Некорректный ID тикета.', 'error');
            }

            $stmt = $pdo->prepare('DELETE FROM tickets WHERE id = :id');
            $stmt->execute(['id' => $ticketId]);

            redirectWithMessage("Тикет #{$ticketId} удалён.", 'success');
        }

        default:
            redirectWithMessage('Неизвестное действие.', 'error');
    }
} catch (Throwable $ex) {
    error_log('Support Tracker Error: ' . $ex->getMessage());
    redirectWithMessage('Ошибка при работе с базой данных. Проверьте подключение в config/db.php.', 'error');
}
