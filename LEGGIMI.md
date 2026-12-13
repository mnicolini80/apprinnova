# Rinnova: installazione su Netsons (cPanel)

Requisiti: hosting Netsons con cPanel, PHP 7.4 o superiore (consigliato 8.2 o 8.3), un database MySQL/MariaDB.

## 1. Crea il database
1. Entra in **cPanel → Database MySQL** (o "Procedura guidata database MySQL").
2. Crea un database, per esempio `rinnova`. cPanel aggiunge il prefisso dell'account: il nome completo sarà tipo `tuoaccount_rinnova`.
3. Crea un utente MySQL con una password robusta (es. `tuoaccount_rinnova`).
4. Aggiungi l'utente al database con **TUTTI I PRIVILEGI**.

## 2. Crea le tabelle
1. Apri **cPanel → phpMyAdmin**, seleziona il database appena creato.
2. Scheda **Importa** → scegli il file `schema.sql` → **Esegui**.
   Vengono create le tabelle, i colori dei biglietti e il Listino base.

## 3. Carica i file
1. Decidi dove mettere l'app:
   - nel dominio principale: cartella `public_html`;
   - oppure in una sottocartella, es. `public_html/lavorazioni` (sarà `https://tuodominio.it/lavorazioni`);
   - oppure in un sottodominio creato da cPanel (es. `lab.tuodominio.it`).
2. Con **cPanel → Gestione file** carica lo zip nella cartella scelta e usa **Estrai**. Oppure carica i file via FTP.
   Attenzione: il file `.htaccess` inizia con il punto ed è nascosto. In Gestione file attiva "Mostra file nascosti" per vederlo.

## 4. Configura la connessione
1. Nella cartella dell'app copia `config.esempio.php` e rinomina la copia in `config.php`.
2. Modifica `config.php` e inserisci nome database, utente e password del punto 1.

## 5. Certificato HTTPS
In **cPanel → SSL/TLS Status** (AutoSSL / Let's Encrypt) verifica che il dominio abbia il certificato attivo. L'app forza sempre l'HTTPS: le password viaggiano cifrate.

## 6. Permessi
La cartella `dati/foto` deve essere scrivibile da PHP (permessi 755, sono quelli standard). Non è raggiungibile dal web: le foto si vedono solo dall'app, dopo l'accesso.

## 7. Primo accesso
Apri l'indirizzo dell'app: al primo avvio ti chiede di **creare l'amministratore** (nome, email, password). Poi da **Impostazioni** crei gli altri utenti (es. tuo padre come Operatore).

## 8. Icona sul telefono
- **iPhone**: apri l'app con Safari → pulsante Condividi → **Aggiungi alla schermata Home**. Compare l'icona "Rinnova" e l'app si apre a tutto schermo, senza barre del browser.
- **Android**: Chrome → menu ⋮ → **Aggiungi a schermata Home** (o Installa app).
Al primo avvio dall'icona va fatto l'accesso una volta (spunta "Ricordami").

## 9. Portare i dati dall'app di Claude
1. Nell'app su Claude vai in **Dati e backup → Scarica backup JSON**.
2. Nella webapp, da amministratore, vai in **Dati e backup → Importa** e scegli quel file.
   Vengono importati lavanderie, listini, pezzi (con i loro codici), colori e numerazione.
   Le foto e gli utenti non passano: gli utenti si ricreano da Impostazioni.

## Backup
- Dati: **Dati e backup → Scarica backup JSON**, oppure da phpMyAdmin → Esporta.
- Foto: scarica la cartella `dati/foto` da Gestione file (o usa i backup automatici Netsons).

## Problemi comuni
- **"Server non raggiungibile" o pagina bianca**: controlla `config.php` (nome database con prefisso, utente, password) e la versione PHP in cPanel → Seleziona versione PHP. Serve l'estensione `pdo_mysql` (attiva di default); per ridimensionare le foto serve `gd`.
- **Le foto non si caricano**: verifica che `dati/foto` esista e sia scrivibile. Il limite di upload di PHP (upload_max_filesize) deve essere almeno 8M; l'app comunque riduce le foto prima di inviarle.
- **Password dimenticata dell'unico amministratore**: in phpMyAdmin svuota la tabella `utenti`; al prossimo accesso l'app chiederà di creare di nuovo l'amministratore (i dati restano).

## Pubblicazione automatica da GitHub
Ogni modifica unita (merge) nel ramo `main` viene pubblicata da sola su Netsons via FTP sicuro (GitHub → Actions → "Pubblica su Netsons"; si può lanciare anche a mano con "Run workflow").
Le modifiche arrivano sempre come pull request: la pubblicazione parte solo quando premi **Merge** su GitHub.
Segreti da impostare una volta in GitHub → Settings → Secrets and variables → Actions:
- `FTP_SERVER`: server FTP di Netsons (lo trovi in cPanel → Account FTP → Configura client FTP), es. `ftp.tuodominio.it`
- `FTP_USERNAME` / `FTP_PASSWORD`: un account FTP creato in cPanel → Account FTP
- `FTP_CARTELLA`: cartella di destinazione vista da quell'account, con la barra finale, es. `/public_html/lavorazioni/`
`config.php` e le foto non sono su GitHub e la pubblicazione non li tocca mai.
