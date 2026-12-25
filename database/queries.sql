-- =====================================================
-- Полезные аналитические SQL-запросы для портфолио
-- (Часто встречаются на собеседованиях в Support L2 / QA / Junior Dev)
-- =====================================================

USE support_tracker;

-- 1. Количество тикетов по каждому статусу
SELECT
    status,
    COUNT(*) AS total_tickets
FROM tickets
GROUP BY status
ORDER BY total_tickets DESC;

-- 2. Все открытые тикеты высокого приоритета с названием категории
SELECT
    t.id,
    t.title,
    c.name AS category_name,
    t.client_email,
    t.created_at
FROM tickets t
INNER JOIN categories c ON c.id = t.category_id
WHERE t.status IN ('open', 'in_progress')
  AND t.priority = 'high'
ORDER BY t.created_at ASC;

-- 3. Количество обращений в каждой категории (включая категории без тикетов)
SELECT
    c.name AS category_name,
    COUNT(t.id) AS ticket_count
FROM categories c
LEFT JOIN tickets t ON t.category_id = c.id
GROUP BY c.id, c.name
ORDER BY ticket_count DESC, c.name ASC;

-- 4. Тикеты без единого ответа поддержки (поиск «зависших» обращений)
SELECT
    t.id,
    t.title,
    t.status,
    t.priority,
    t.created_at
FROM tickets t
LEFT JOIN ticket_comments tc
    ON tc.ticket_id = t.id
   AND tc.author_role = 'support'
WHERE t.status IN ('open', 'in_progress')
  AND tc.id IS NULL
ORDER BY t.created_at ASC;

-- 5. Сводка по приоритетам с долей в процентах
SELECT
    priority,
    COUNT(*) AS cnt,
    ROUND(COUNT(*) * 100.0 / SUM(COUNT(*)) OVER (), 1) AS share_percent
FROM tickets
GROUP BY priority
ORDER BY FIELD(priority, 'high', 'medium', 'low');

-- 6. Тикеты, созданные за последние 48 часов, с числом комментариев
SELECT
    t.id,
    t.title,
    c.name AS category_name,
    COUNT(tc.id) AS comments_count,
    t.created_at
FROM tickets t
INNER JOIN categories c ON c.id = t.category_id
LEFT JOIN ticket_comments tc ON tc.ticket_id = t.id
WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 48 HOUR)
GROUP BY t.id, t.title, c.name, t.created_at
ORDER BY t.created_at DESC;
