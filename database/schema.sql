-- Схема БД для учёта заявок техподдержки (MySQL 8)

CREATE DATABASE IF NOT EXISTS support_tracker
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE support_tracker;

CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS tickets (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    client_email VARCHAR(150) NOT NULL,
    category_id INT UNSIGNED NOT NULL,
    priority ENUM('low', 'medium', 'high') NOT NULL DEFAULT 'medium',
    status ENUM('open', 'in_progress', 'resolved', 'closed') NOT NULL DEFAULT 'open',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_tickets_category
        FOREIGN KEY (category_id) REFERENCES categories(id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,
    INDEX idx_tickets_status (status),
    INDEX idx_tickets_priority (priority),
    INDEX idx_tickets_created_at (created_at)
) ENGINE=InnoDB;

-- При удалении тикета его комментарии удаляются каскадно
CREATE TABLE IF NOT EXISTS ticket_comments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ticket_id INT UNSIGNED NOT NULL,
    author_name VARCHAR(80) NOT NULL,
    author_role ENUM('client', 'support') NOT NULL DEFAULT 'support',
    body TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_comments_ticket
        FOREIGN KEY (ticket_id) REFERENCES tickets(id)
        ON DELETE CASCADE,
    INDEX idx_comments_ticket_id (ticket_id)
) ENGINE=InnoDB;

INSERT IGNORE INTO categories (name) VALUES
    ('Доступ и авторизация'),
    ('Ошибки сайта'),
    ('Оплата и биллинг'),
    ('Базы данных и отчёты');

INSERT INTO tickets (title, description, client_email, category_id, priority, status, created_at) VALUES
    (
        'Ошибка 502 при открытии личного кабинета',
        'После входа в аккаунт через Chrome на Windows 11 периодически появляется ошибка 502 Bad Gateway.',
        'ivan.petrov@example.com',
        2,
        'high',
        'open',
        DATE_SUB(NOW(), INTERVAL 3 HOUR)
    ),
    (
        'Не приходит письмо для сброса пароля',
        'Пробовал восстановить доступ три раза, папку «Спам» проверял. Письмо не поступает в течение часа.',
        'maria.s@example.com',
        1,
        'high',
        'in_progress',
        DATE_SUB(NOW(), INTERVAL 1 DAY)
    ),
    (
        'Расхождение в выгрузке заказов за ноябрь',
        'В отчёте CSV отсутствует часть отменённых заказов, нужно сверить выборку по статусу cancelled.',
        'buh@stroykom.test',
        4,
        'medium',
        'open',
        DATE_SUB(NOW(), INTERVAL 2 DAY)
    ),
    (
        'Двойное списание за подписку',
        'Клиент оплатил тариф Pro картой, в истории банка отображаются две одинаковые операции.',
        'olga.k@example.com',
        3,
        'high',
        'resolved',
        DATE_SUB(NOW(), INTERVAL 4 DAY)
    ),
    (
        'Не сохраняется номер телефона в профиле',
        'При вводе номера с пробелами форма сбрасывается без сообщения об ошибке.',
        'dmitry.v@example.com',
        2,
        'low',
        'closed',
        DATE_SUB(NOW(), INTERVAL 6 DAY)
    ),
    (
        'Запрос гостевого доступа для нового аналитика',
        'Прошу выдать доступ только на чтение к разделу статистики для сотрудника analytics@example.com.',
        'lead@example.com',
        1,
        'medium',
        'open',
        DATE_SUB(NOW(), INTERVAL 8 HOUR)
    );

INSERT INTO ticket_comments (ticket_id, author_name, author_role, body) VALUES
    (2, 'Поддержка L2', 'support', 'Проверили логи почтового шлюза — письмо задержалось из-за временного лимита домена. Отправили повторно.'),
    (4, 'Поддержка L2', 'support', 'Вторая транзакция находилась в статусе Hold. Отменили удержание, средства вернутся в течение 1–3 рабочих дней.');
