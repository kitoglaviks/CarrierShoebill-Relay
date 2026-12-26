CREATE TABLE IF NOT EXISTS cs_blobs (
    id CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    owner_fpr CHAR(64) NOT NULL,
    write_hash CHAR(64) NOT NULL,
    bytes_reserved BIGINT UNSIGNED NOT NULL,
    expires_at DATETIME NOT NULL,
    KEY cs_expires(expires_at), KEY cs_owner(owner_fpr)
) ENGINE=InnoDB;
CREATE TABLE IF NOT EXISTS cs_buckets (
    bucket CHAR(64) PRIMARY KEY,
    window_id BIGINT NOT NULL,
    hits INT UNSIGNED NOT NULL,
    KEY cs_window(window_id)
) ENGINE=InnoDB;
