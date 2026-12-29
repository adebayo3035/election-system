-- ============================================================
-- Kingrem Election Management System — Schema
-- MySQL 8+ / MariaDB 10.4+  (XAMPP default)
-- ============================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ------------------------------------------------------------
-- admins
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS admins (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name            VARCHAR(120)    NOT NULL,
    email           VARCHAR(190)    NOT NULL,
    password_hash   VARCHAR(255)    NOT NULL,
    role            ENUM('admin')   NOT NULL DEFAULT 'admin',
    is_active       TINYINT(1)      NOT NULL DEFAULT 1,
    last_login_at   DATETIME        NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- invite_codes  (single-use codes for subsequent admin signups)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS invite_codes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    code            VARCHAR(64)     NOT NULL,
    created_by      INT UNSIGNED    NULL,
    used_by         INT UNSIGNED    NULL,
    used_at         DATETIME        NULL,
    expires_at      DATETIME        NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_invite_code (code),
    KEY idx_invite_used_by (used_by),
    CONSTRAINT fk_invite_created_by FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL,
    CONSTRAINT fk_invite_used_by    FOREIGN KEY (used_by)    REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- elections
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS elections (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    title           VARCHAR(190)    NOT NULL,
    description     TEXT            NULL,
    notes           TEXT            NULL,
    year            SMALLINT UNSIGNED NOT NULL,
    team_name       VARCHAR(120)    NOT NULL DEFAULT 'Kingrem',
    status          ENUM('draft','active','ended') NOT NULL DEFAULT 'draft',
    type            ENUM('general','by_election') NOT NULL DEFAULT 'general',
    started_at      DATETIME        NULL,
    ended_at        DATETIME        NULL,
    results_public  TINYINT(1)      NOT NULL DEFAULT 1,
    active_guard    TINYINT GENERATED ALWAYS AS (IF(status = 'active', 1, NULL)) STORED,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_elections_active_guard (active_guard),
    KEY idx_elections_status (status),
    KEY idx_elections_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- positions
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS positions (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    election_id     INT UNSIGNED    NOT NULL,
    name            VARCHAR(120)    NOT NULL,
    description     VARCHAR(255)    NULL,
    max_winners     TINYINT UNSIGNED NOT NULL DEFAULT 1,
    display_order   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_positions_election (election_id),
    CONSTRAINT fk_positions_election FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- candidates
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS candidates (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    position_id     INT UNSIGNED    NOT NULL,
    full_name       VARCHAR(150)    NOT NULL,
    nickname        VARCHAR(80)     NOT NULL,
    photo_path      VARCHAR(255)    NOT NULL,
    manifesto       TEXT            NULL,
    display_order   SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_active       TINYINT(1)      NOT NULL DEFAULT 1,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_candidates_position (position_id),
    KEY idx_candidates_active (is_active),
    CONSTRAINT fk_candidates_position FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- tokens  (one-time voting tokens)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS tokens (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    election_id     INT UNSIGNED    NOT NULL,
    position_id     INT UNSIGNED    NULL,
    electorate_id   INT UNSIGNED    NULL,          -- reserved for future member registry
    code            VARCHAR(40)     NOT NULL,
    label           VARCHAR(150)    NULL,          -- admin-typed name/note for manual accreditation
    status          ENUM('unused','used','revoked') NOT NULL DEFAULT 'unused',
    created_by      INT UNSIGNED    NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    used_at         DATETIME        NULL,
    revoked_at      DATETIME        NULL,
    expires_at      DATETIME        NULL,
    UNIQUE KEY uq_tokens_code (code),
    KEY idx_tokens_election (election_id),
    KEY idx_tokens_position (position_id),
    KEY idx_tokens_status (status),
    KEY idx_tokens_label (label),
    CONSTRAINT fk_tokens_election FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
    CONSTRAINT fk_tokens_position FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE SET NULL,
    CONSTRAINT fk_tokens_created_by FOREIGN KEY (created_by) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- votes  (secret ballot: link exists in DB but never exposed)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS votes (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    election_id     INT UNSIGNED    NOT NULL,
    position_id     INT UNSIGNED    NOT NULL,
    token_id        INT UNSIGNED    NOT NULL,
    candidate_id    INT UNSIGNED    NOT NULL,
    cast_at         DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    ip_address      VARCHAR(45)     NULL,
    UNIQUE KEY uq_votes_token (token_id),          -- hard guarantee: one vote per token
    KEY idx_votes_election (election_id),
    KEY idx_votes_position (position_id),
    KEY idx_votes_candidate (candidate_id),
    KEY idx_votes_cast_at (cast_at),
    CONSTRAINT fk_votes_election  FOREIGN KEY (election_id)  REFERENCES elections(id)  ON DELETE CASCADE,
    CONSTRAINT fk_votes_position  FOREIGN KEY (position_id)  REFERENCES positions(id)  ON DELETE CASCADE,
    CONSTRAINT fk_votes_token     FOREIGN KEY (token_id)     REFERENCES tokens(id)     ON DELETE CASCADE,
    CONSTRAINT fk_votes_candidate FOREIGN KEY (candidate_id) REFERENCES candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- results  (immutable snapshot written when election ends)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS results (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    election_id     INT UNSIGNED    NOT NULL,
    position_id     INT UNSIGNED    NOT NULL,
    candidate_id    INT UNSIGNED    NOT NULL,
    candidate_name  VARCHAR(150)    NOT NULL,
    candidate_nickname VARCHAR(80)  NOT NULL,
    photo_path      VARCHAR(255)    NULL,
    votes           INT UNSIGNED    NOT NULL DEFAULT 0,
    percentage      DECIMAL(6,2)    NOT NULL DEFAULT 0.00,
    rank_no         SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    is_winner       TINYINT(1)      NOT NULL DEFAULT 0,
    computed_at     DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_results_unique (election_id, position_id, candidate_id),
    KEY idx_results_election (election_id),
    CONSTRAINT fk_results_election FOREIGN KEY (election_id) REFERENCES elections(id) ON DELETE CASCADE,
    CONSTRAINT fk_results_position FOREIGN KEY (position_id) REFERENCES positions(id) ON DELETE CASCADE,
    CONSTRAINT fk_results_candidate FOREIGN KEY (candidate_id) REFERENCES candidates(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- settings  (key-value, fully configurable)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
    setting_key     VARCHAR(80)     NOT NULL PRIMARY KEY,
    setting_value   TEXT            NULL,
    updated_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- audit_logs
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS audit_logs (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    admin_id        INT UNSIGNED    NULL,
    action          VARCHAR(80)     NOT NULL,
    details         JSON            NULL,
    ip_address      VARCHAR(45)     NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_audit_admin (admin_id),
    KEY idx_audit_action (action),
    KEY idx_audit_created (created_at),
    CONSTRAINT fk_audit_admin FOREIGN KEY (admin_id) REFERENCES admins(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- failed_token_attempts  (simple rate limiting)
-- ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS failed_token_attempts (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip_address      VARCHAR(45)     NOT NULL,
    attempted_code  VARCHAR(40)     NULL,
    created_at      DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_fta_ip_time (ip_address, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;