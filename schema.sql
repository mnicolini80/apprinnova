-- Rinnova · Gestione lavorazioni
-- Schema MySQL / MariaDB (utf8mb4). Importalo da phpMyAdmin nel database creato da cPanel.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS utenti (
  id            VARCHAR(32)  NOT NULL PRIMARY KEY,
  nome          VARCHAR(120) NOT NULL,
  email         VARCHAR(160) NOT NULL UNIQUE,
  ruolo         ENUM('admin','operatore') NOT NULL DEFAULT 'operatore',
  attivo        TINYINT(1)   NOT NULL DEFAULT 1,
  pw_hash       VARCHAR(255) NOT NULL,
  creato_il     DATETIME(3)  NOT NULL,
  aggiornato_il DATETIME(3)  NOT NULL,
  KEY (aggiornato_il)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listini (
  id            VARCHAR(32)  NOT NULL PRIMARY KEY,
  nome          VARCHAR(120) NOT NULL,
  predefinito   TINYINT(1)   NOT NULL DEFAULT 0,
  note          TEXT NULL,
  creato_il     DATETIME(3)  NOT NULL,
  aggiornato_il DATETIME(3)  NOT NULL,
  KEY (aggiornato_il)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS listino_voci (
  id         VARCHAR(32)   NOT NULL PRIMARY KEY,
  listino_id VARCHAR(32)   NOT NULL,
  categoria  VARCHAR(60)   NULL,
  nome       VARCHAR(160)  NOT NULL,
  prezzo     DECIMAL(10,2) NOT NULL DEFAULT 0,
  ordine     INT           NOT NULL DEFAULT 0,
  KEY (listino_id),
  CONSTRAINT fk_voci_listino FOREIGN KEY (listino_id) REFERENCES listini(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS lavanderie (
  id            VARCHAR(32)  NOT NULL PRIMARY KEY,
  nome          VARCHAR(160) NOT NULL,
  referente     VARCHAR(120) NULL,
  telefono      VARCHAR(40)  NULL,
  email         VARCHAR(160) NULL,
  piva          VARCHAR(20)  NULL,
  indirizzo     VARCHAR(255) NULL,
  note          TEXT NULL,
  listino_id    VARCHAR(32)  NULL,          -- NULL = listino predefinito
  attiva        TINYINT(1)   NOT NULL DEFAULT 1,
  creato_il     DATETIME(3)  NOT NULL,
  aggiornato_il DATETIME(3)  NOT NULL,
  KEY (aggiornato_il)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pezzi (
  id               VARCHAR(32)   NOT NULL PRIMARY KEY,
  codice           VARCHAR(12)   NOT NULL UNIQUE,   -- es. 26-0014
  id_lav           VARCHAR(40)   NULL,              -- numero sul biglietto della lavanderia
  colore_biglietto VARCHAR(40)   NULL,
  lavanderia_id    VARCHAR(32)   NOT NULL,
  listino_id       VARCHAR(32)   NULL,
  voce_id          VARCHAR(32)   NULL,
  tipo             VARCHAR(160)  NULL,              -- voce di listino scelta (es. Scarpe)
  descrizione      VARCHAR(255)  NULL,
  marca            VARCHAR(80)   NULL,
  colore           VARCHAR(60)   NULL,
  totale           DECIMAL(10,2) NOT NULL DEFAULT 0,
  stato            ENUM('lavorazione','pronto','consegnato') NOT NULL DEFAULT 'lavorazione',
  data_ingresso    DATE NULL,
  data_prevista    DATE NULL,
  data_pronto      DATE NULL,
  data_consegna    DATE NULL,
  note             TEXT NULL,
  archiviato       TINYINT(1)    NOT NULL DEFAULT 0,
  archiviato_il    DATETIME(3)   NULL,
  creato_da        VARCHAR(32)   NULL,
  creato_il        DATETIME(3)   NOT NULL,
  aggiornato_il    DATETIME(3)   NOT NULL,
  KEY (lavanderia_id), KEY (stato), KEY (aggiornato_il)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS pezzo_foto (
  id        VARCHAR(40) NOT NULL PRIMARY KEY,
  pezzo_id  VARCHAR(32) NOT NULL,
  fase      ENUM('prima','dopo') NOT NULL,
  file      VARCHAR(120) NOT NULL,             -- nome file nella cartella dati/foto
  creato_il DATETIME(3) NOT NULL,
  KEY (pezzo_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- numerazione codici: una riga per anno (es. 26 -> ultimo numero usato)
CREATE TABLE IF NOT EXISTS contatori (
  anno   CHAR(2) NOT NULL PRIMARY KEY,
  ultimo INT     NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- impostazioni (colori dei biglietti, anno attivo…) come JSON
CREATE TABLE IF NOT EXISTS impostazioni (
  chiave        VARCHAR(60) NOT NULL PRIMARY KEY,
  valore        TEXT NOT NULL,
  aggiornato_il DATETIME(3) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- registro eliminazioni, serve a sincronizzare gli altri dispositivi aperti
CREATE TABLE IF NOT EXISTS eliminati (
  n         BIGINT AUTO_INCREMENT PRIMARY KEY,
  tabella   VARCHAR(20) NOT NULL,
  rif_id    VARCHAR(40) NOT NULL,
  quando    DATETIME(3) NOT NULL,
  KEY (quando)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO impostazioni (chiave, valore, aggiornato_il) VALUES
('colori_biglietto', '[{"nome":"Bianco","hex":"#ffffff"},{"nome":"Verde","hex":"#2e9e4f"},{"nome":"Giallo","hex":"#f5c518"},{"nome":"Arancio","hex":"#ff8a1f"},{"nome":"Rosso","hex":"#e0473a"},{"nome":"Blu","hex":"#2f6fdb"},{"nome":"Marrone","hex":"#8b5a2b"}]', NOW(3));

-- Listino base (dal listino cartaceo)
INSERT IGNORE INTO listini (id, nome, predefinito, note, creato_il, aggiornato_il) VALUES
('base', 'Listino base', 1, 'Calzature: prezzo comprensivo di impermeabilizzazione. Borse e zaini scout/trekking: fattibilità da valutare al momento.', NOW(3), NOW(3));
INSERT IGNORE INTO listino_voci (id, listino_id, categoria, nome, prezzo, ordine) VALUES
('v01', 'base', 'Calzature', 'Scarpe (qualsiasi genere)', 13, 0),
('v02', 'base', 'Calzature', 'Stivali e stivaletti', 13, 1),
('v03', 'base', 'Calzature', 'Scarponi', 13, 2),
('v04', 'base', 'Calzature', 'Scarpe da lavoro / antinfortunistiche', 13, 3),
('v05', 'base', 'Calzature', 'UGG', 13, 4),
('v06', 'base', 'Calzature', 'Ciabatte Birkenstock', 13, 5),
('v07', 'base', 'Calzature', 'Ciabatte generiche', 10, 6),
('v08', 'base', 'Borse, trolley e zaini', 'Borsa (da valutare)', 15, 7),
('v09', 'base', 'Borse, trolley e zaini', 'Trolley da viaggio', 15, 8),
('v10', 'base', 'Borse, trolley e zaini', 'Trolley scuola', 15, 9),
('v11', 'base', 'Borse, trolley e zaini', 'Zaino scout / trekking (da valutare)', 15, 10),
('v12', 'base', 'Borse, trolley e zaini', 'Zaino scuola o generico', 10, 11),
('v13', 'base', 'Bimbo', 'Navetta', 15, 12),
('v14', 'base', 'Bimbo', 'Ovetto', 15, 13),
('v15', 'base', 'Bimbo', 'Passeggino', 20, 14),
('v16', 'base', 'Bimbo', 'Seggiolino auto', 20, 15),
('v17', 'base', 'Bimbo', 'Materasso lettino (piccole dimensioni)', 20, 16),
('v18', 'base', 'Altro', 'Casco', 15, 17);
