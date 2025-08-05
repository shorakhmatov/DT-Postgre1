
-- Заполнение категорий
INSERT INTO categories (name, description) VALUES
('Электроника', 'Электронные устройства и гаджеты'),
('Одежда', 'Мужская и женская одежда'),
('Книги', 'Художественная и техническая литература'),
('Спорт', 'Спортивные товары и инвентарь'),
('Дом и сад', 'Товары для дома и садоводства');

-- Заполнение продуктов
INSERT INTO products (name, category_id, price, description, stock_quantity) VALUES
('iPhone 15', 1, 89990.00, 'Смартфон Apple iPhone 15', 50),
('Samsung Galaxy S24', 1, 79990.00, 'Смартфон Samsung Galaxy S24', 30),
('Ноутбук MacBook Air', 1, 129990.00, 'Ноутбук Apple MacBook Air M2', 20),
('Джинсы Levi''s', 2, 5990.00, 'Классические джинсы Levi''s 501', 100),
('Футболка Nike', 2, 2990.00, 'Спортивная футболка Nike', 150),
('Война и мир', 3, 890.00, 'Роман Л.Н. Толстого', 75),
('JavaScript: The Good Parts', 3, 2490.00, 'Книга по программированию', 25),
('Футбольный мяч', 4, 1990.00, 'Профессиональный футбольный мяч', 40),
('Беговые кроссовки', 4, 8990.00, 'Кроссовки для бега Adidas', 60),
('Кофеварка', 5, 15990.00, 'Автоматическая кофеварка', 15);

-- Заполнение начальной статистики
INSERT INTO statistics (stat_type, stat_key, stat_value, numeric_value) VALUES
('system', 'total_orders', '0', 0),
('system', 'total_products_sold', '0', 0),
('system', 'last_order_time', NULL, NULL),
('performance', 'avg_order_processing_time', '0', 0);

-- Создание нескольких тестовых заказов для демонстрации
INSERT INTO orders (order_number, customer_name, customer_email, total_amount, status, purchase_time) VALUES
('ORD-001', 'Иван Петров', 'ivan@example.com', 89990.00, 'completed', CURRENT_TIMESTAMP - INTERVAL '5 hours'),
('ORD-002', 'Мария Сидорова', 'maria@example.com', 8980.00, 'completed', CURRENT_TIMESTAMP - INTERVAL '4 hours'),
('ORD-003', 'Алексей Козлов', 'alex@example.com', 2990.00, 'completed', CURRENT_TIMESTAMP - INTERVAL '3 hours');

-- Заполнение деталей заказов
INSERT INTO order_items (order_id, product_id, quantity, unit_price, total_price) VALUES
(1, 1, 1, 89990.00, 89990.00),
(2, 4, 1, 5990.00, 5990.00),
(2, 5, 1, 2990.00, 2990.00),
(3, 5, 1, 2990.00, 2990.00);
