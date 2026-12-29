-- ============================================================
-- Seed data
-- ============================================================

-- Default settings (INSERT IGNORE so re-running is safe)
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
    ('team_name',               'Kingrem'),
    ('election_title',          'Kingrem Executive Election'),
    ('election_year',           '2027'),
    ('token_prefix',            'KNG'),
    ('brand_color',             '#0ea5e9'),
    ('team_logo',               ''),
    ('monitor_poll_seconds',    '4'),
    ('kiosk_reset_seconds',     '5'),
    ('candidate_photo_required','1'),
    ('max_photo_size_kb',       '2048'),
    ('results_visibility',      'public'),
    ('registration_open',       '1');

-- Default election (DRAFT) if none exists
INSERT INTO elections (title, year, team_name, status, type, results_public)
SELECT 'Kingrem Executive Election', 2027, 'Kingrem', 'draft', 'general', 1
WHERE NOT EXISTS (SELECT 1 FROM elections);

-- Default position: Coordinator, under the first election
INSERT INTO positions (election_id, name, description, max_winners, display_order)
SELECT e.id, 'Coordinator', 'Coordinates the affairs of the team for the year.', 1, 1
FROM elections e
WHERE NOT EXISTS (SELECT 1 FROM positions WHERE name = 'Coordinator')
ORDER BY e.id ASC
LIMIT 1;