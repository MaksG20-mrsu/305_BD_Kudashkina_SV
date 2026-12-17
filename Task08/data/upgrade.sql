
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS master_services (
    master_id INTEGER NOT NULL,
    service_id INTEGER NOT NULL,

    PRIMARY KEY (master_id, service_id),

    FOREIGN KEY (master_id)
        REFERENCES employees(employee_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT,

    FOREIGN KEY (service_id)
        REFERENCES services(service_id)
        ON UPDATE CASCADE
        ON DELETE RESTRICT
);

-- Демонстрационные услуги мастеров

INSERT OR IGNORE INTO master_services
(master_id, service_id)
VALUES
(1, 1),
(1, 2),
(1, 3),
(2, 2),
(2, 4),
(2, 5);
