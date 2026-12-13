<?php
// Copia questo file come config.php e inserisci i dati del database creato in cPanel.
return [
  'db_host' => 'localhost',
  'db_name' => 'utente_rinnova',     // nome completo del database (cPanel aggiunge il prefisso dell'account)
  'db_user' => 'utente_rinnova',     // utente MySQL associato al database
  'db_pass' => 'METTI-QUI-LA-PASSWORD',
  // cartella dove salvare le foto (deve essere scrivibile). Di default: dati/foto dentro l'app
  'foto_dir' => __DIR__ . '/dati/foto',
  // durata dell'accesso con "Ricordami" (giorni)
  'ricordami_giorni' => 30,
];
