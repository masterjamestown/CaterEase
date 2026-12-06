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
