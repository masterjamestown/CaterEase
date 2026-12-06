USE catering_management;

-- Sample packages tiered by guest capacity (minimum_guests – maximum_guests).
-- Together they cover 10 to 2000 guests, the booking-wide maximum
-- (CATEREASE_BOOKING_MAX_GUESTS). Run this after `php artisan migrate`,
-- which adds the maximum_guests column.
--
-- Safe to re-run: existing packages keep their details; a package that has
-- no guest maximum yet gets the one listed here, unless an admin has raised
-- its minimum above that maximum. Needs MySQL 8.0.19 or newer (row alias).
INSERT INTO packages (name, description, price_per_guest, minimum_guests, maximum_guests)
VALUES
    ('Intimate Gathering', 'A cozy plated or family-style spread for small celebrations, dinners, and meetings.', 550.00, 10, 30),
    ('Classic Celebration', 'A welcoming buffet with crowd-favorite dishes, rice, drinks, and dessert.', 450.00, 30, 80),
    ('Golden Occasion', 'A premium banquet selection for birthdays, reunions, and milestones.', 650.00, 40, 150),
    ('Grand Feast', 'An elevated event menu with a wider selection of mains, sides, and sweets.', 850.00, 50, 300),
    ('Corporate Banquet', 'A polished buffet for company parties, seminars, and conferences, with coffee and snack stations.', 600.00, 100, 500),
    ('Royal Wedding Reception', 'A full-service reception menu with carving station, dessert table, and dedicated servers.', 950.00, 150, 800),
    ('Mega Event Buffet', 'A high-volume buffet built for town fiestas, company outings, and large community events.', 400.00, 500, 2000)
AS new
ON DUPLICATE KEY UPDATE
    maximum_guests = CASE
        WHEN packages.maximum_guests IS NULL AND new.maximum_guests >= packages.minimum_guests
            THEN new.maximum_guests
        ELSE packages.maximum_guests
    END;

-- Sample menus (dishes grouped by course) for the packages above, matched by
-- package name. Run after `php artisan migrate`, which creates package_menu_items.
-- Safe to re-run: a package that already has any dish keeps its menu as it is.
-- Mirrors laravel-backend/database/seeders/PackageMenuSeeder.php.

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Chicken Cordon Bleu' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Caldereta' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Garlic Butter Shrimp' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Canton' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Garden Salad with Mango Vinaigrette' AS name, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Leche Flan' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'House Iced Tea' AS name, 0 AS sort_order
) AS m
WHERE p.name = 'Intimate Gathering'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Pork Barbecue Skewers' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Crispy Fried Chicken' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Pork Menudo' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Bihon' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Lumpiang Shanghai' AS name, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Buko Pandan' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'House Iced Tea' AS name, 0 AS sort_order
) AS m
WHERE p.name = 'Classic Celebration'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Lechon Kawali' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Inasal' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Mechado' AS name, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Sweet and Sour Fish Fillet' AS name, 3 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Java Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Malabon' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Chopsuey' AS name, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Mango Graham Float' AS name, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Maja Blanca' AS name, 1 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Four Seasons Juice' AS name, 0 AS sort_order
) AS m
WHERE p.name = 'Golden Occasion'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Herb-Grilled Chicken' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Grilled Tilapia' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Pork Sisig' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Fresh Lumpia' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Ensaladang Talong' AS name, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Mango Sago' AS name, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Buko Pandan' AS name, 1 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Calamansi Juice' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Cucumber Lemonade' AS name, 1 AS sort_order
) AS m
WHERE p.name = 'Garden Gathering'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Lechon Liempo' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Kare-Kare' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Galantina' AS name, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Baked Salmon in Lemon Butter' AS name, 3 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Garlic Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Palabok' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Buttered Vegetables' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Caesar Salad' AS name, 3 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Leche Flan' AS name, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Ube Halaya' AS name, 1 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Creamy Fruit Salad' AS name, 2 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Four Seasons Juice' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'House Iced Tea' AS name, 1 AS sort_order
) AS m
WHERE p.name = 'Grand Feast'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Chicken Teriyaki' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef with Broccoli' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Fish Fillet with Tartar Sauce' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Baked Macaroni' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Garden Salad' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Clubhouse Sandwiches' AS name, 3 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Chocolate Brownies' AS name, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Fresh Fruit Platter' AS name, 1 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Brewed Coffee' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'House Iced Tea' AS name, 1 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Bottled Water' AS name, 2 AS sort_order
) AS m
WHERE p.name = 'Corporate Banquet'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Roast Beef Carving Station' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Lechon Cebu' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Cordon Bleu' AS name, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Prawns Thermidor' AS name, 3 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Seafood Paella' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Creamy Carbonara' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Buttered Vegetables' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Caesar Salad' AS name, 3 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Dessert Table of Mini Cakes and Pastries' AS name, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Panna Cotta' AS name, 1 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Leche Flan' AS name, 2 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Cucumber Lemonade' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Four Seasons Juice' AS name, 1 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Brewed Coffee' AS name, 2 AS sort_order
) AS m
WHERE p.name = 'Royal Wedding Reception'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_menu_items (package_id, course, name, sort_order)
SELECT p.package_id, m.course, m.name, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Pork Adobo' AS name, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Crispy Fried Chicken' AS name, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Pork Barbecue Skewers' AS name, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Bihon' AS name, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Chopsuey' AS name, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Buko Salad' AS name, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'House Iced Tea' AS name, 0 AS sort_order
) AS m
WHERE p.name = 'Mega Event Buffet'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

-- Halal packages: halal dishes only, so no pork, no lard
-- and no alcohol. Run after `php artisan migrate`, which adds packages.is_halal,
-- package_menu_items.is_choice and package_course_choices. Dishes with
-- is_choice = 1 are options; the customer picks choose_count of them.
-- Safe to re-run: an existing package (by name) and its menu are left as they are.
-- Mirrors laravel-backend/database/seeders/HalalPackageSeeder.php.

INSERT INTO packages (name, description, price_per_guest, minimum_guests, maximum_guests, is_active, is_halal)
SELECT 'Halal Family Feast', 'A halal buffet for family gatherings and birthdays. All dishes are halal: no pork, no lard and no alcohol.', 550.00, 20, 100, 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM packages WHERE name = 'Halal Family Feast');

INSERT INTO package_menu_items (package_id, course, name, is_choice, sort_order)
SELECT p.package_id, m.course, m.name, m.is_choice, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Chicken Satti' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Caldereta' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Piaparan' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Grilled Tuna Belly' AS name, 1 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Kare-Kare' AS name, 1 AS is_choice, 4 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Bihon with Chicken' AS name, 0 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Ginataang Gulay' AS name, 0 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Panggi-Panggi' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Leche Flan' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Buko Pandan' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Calamansi Juice' AS name, 0 AS is_choice, 0 AS sort_order
) AS m
WHERE p.name = 'Halal Family Feast'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_course_choices (package_id, course, choose_count)
SELECT p.package_id, c.course, c.choose_count
FROM packages p
JOIN (
    SELECT 'main' AS course, 2 AS choose_count
    UNION ALL SELECT 'dessert' AS course, 1 AS choose_count
) AS c
WHERE p.name = 'Halal Family Feast'
  AND NOT EXISTS (SELECT 1 FROM package_course_choices x WHERE x.package_id = p.package_id);

INSERT INTO packages (name, description, price_per_guest, minimum_guests, maximum_guests, is_active, is_halal)
SELECT 'Mindanao Halal Celebration', 'A halal spread of Mindanao favourites for weddings, reunions and celebrations. No pork, no lard and no alcohol.', 750.00, 50, 300, 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM packages WHERE name = 'Mindanao Halal Celebration');

INSERT INTO package_menu_items (package_id, course, name, is_choice, sort_order)
SELECT p.package_id, m.course, m.name, m.is_choice, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Beef Rendang' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Tiyula Itum' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Inasal' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Kulma' AS name, 1 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Sweet and Sour Lapu-Lapu' AS name, 1 AS is_choice, 4 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Pastil' AS name, 1 AS is_choice, 5 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Biryani Rice' AS name, 0 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Lumpiang Gulay' AS name, 0 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Seafood Chopsuey' AS name, 0 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Tinagtag' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Baulo' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Daral' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Mango Float' AS name, 1 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Fresh Buko Juice' AS name, 0 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Kahawa (Native Coffee)' AS name, 0 AS is_choice, 1 AS sort_order
) AS m
WHERE p.name = 'Mindanao Halal Celebration'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_course_choices (package_id, course, choose_count)
SELECT p.package_id, c.course, c.choose_count
FROM packages p
JOIN (
    SELECT 'main' AS course, 3 AS choose_count
    UNION ALL SELECT 'dessert' AS course, 2 AS choose_count
) AS c
WHERE p.name = 'Mindanao Halal Celebration'
  AND NOT EXISTS (SELECT 1 FROM package_course_choices x WHERE x.package_id = p.package_id);

INSERT INTO packages (name, description, price_per_guest, minimum_guests, maximum_guests, is_active, is_halal)
SELECT 'Halal Grand Kenduri', 'A grand halal feast (kenduri) for large weddings, celebrations and community events, with a carving station. No pork, no lard and no alcohol.', 900.00, 100, 1000, 1, 1 FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM packages WHERE name = 'Halal Grand Kenduri');

INSERT INTO package_menu_items (package_id, course, name, is_choice, sort_order)
SELECT p.package_id, m.course, m.name, m.is_choice, m.sort_order
FROM packages p
JOIN (
    SELECT 'main' AS course, 'Roast Beef Carving Station' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Kambing Caldereta' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Biryani' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Beef Satti' AS name, 1 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Rellenong Bangus' AS name, 1 AS is_choice, 4 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Chicken Korma' AS name, 1 AS is_choice, 5 AS sort_order
    UNION ALL SELECT 'main' AS course, 'Grilled Lapu-Lapu' AS name, 1 AS is_choice, 6 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Java Rice' AS name, 0 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Steamed Rice' AS name, 0 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Pancit Canton with Seafood' AS name, 0 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'side' AS course, 'Buttered Vegetables' AS name, 0 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Putli Mandi' AS name, 1 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Panggi-Panggi' AS name, 1 AS is_choice, 1 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Tinagtag' AS name, 1 AS is_choice, 2 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Fruit Platter' AS name, 1 AS is_choice, 3 AS sort_order
    UNION ALL SELECT 'dessert' AS course, 'Mango Graham Cake' AS name, 1 AS is_choice, 4 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Fresh Fruit Juice' AS name, 0 AS is_choice, 0 AS sort_order
    UNION ALL SELECT 'drink' AS course, 'Kahawa (Native Coffee)' AS name, 0 AS is_choice, 1 AS sort_order
) AS m
WHERE p.name = 'Halal Grand Kenduri'
  AND NOT EXISTS (SELECT 1 FROM package_menu_items x WHERE x.package_id = p.package_id);

INSERT INTO package_course_choices (package_id, course, choose_count)
SELECT p.package_id, c.course, c.choose_count
FROM packages p
JOIN (
    SELECT 'main' AS course, 4 AS choose_count
    UNION ALL SELECT 'dessert' AS course, 2 AS choose_count
) AS c
WHERE p.name = 'Halal Grand Kenduri'
  AND NOT EXISTS (SELECT 1 FROM package_course_choices x WHERE x.package_id = p.package_id);
