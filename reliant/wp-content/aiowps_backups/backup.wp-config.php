<?php
/**
 * Podstawowa konfiguracja WordPressa.
 *
 * Skrypt wp-config.php używa tego pliku podczas instalacji.
 * Nie musisz dokonywać konfiguracji przy pomocy przeglądarki internetowej,
 * możesz też skopiować ten plik, nazwać kopię "wp-config.php"
 * i wpisać wartości ręcznie.
 *
 * Ten plik zawiera konfigurację:
 *
 * * ustawień MySQL-a,
 * * tajnych kluczy,
 * * prefiksu nazw tabel w bazie danych,
 * * ABSPATH.
 *
 * @link https://codex.wordpress.org/Editing_wp-config.php
 *
 * @package WordPress
 */

// ** Ustawienia MySQL-a - możesz uzyskać je od administratora Twojego serwera ** //
/** Nazwa bazy danych, której używać ma WordPress */
define('DB_NAME', 'm1429_izebra');

/** Nazwa użytkownika bazy danych MySQL */
define('DB_USER', 'm1429_izebra');

/** Hasło użytkownika bazy danych MySQL */
define('DB_PASSWORD', 'Szczebrzeszyn@@@431');

/** Nazwa hosta serwera MySQL */
define('DB_HOST', 'mysql7.mydevil.net');

/** Kodowanie bazy danych używane do stworzenia tabel w bazie danych. */
define('DB_CHARSET', 'utf8');

/** Typ porównań w bazie danych. Nie zmieniaj tego ustawienia, jeśli masz jakieś wątpliwości. */
define('DB_COLLATE', '');

/**#@+
 * Unikatowe klucze uwierzytelniania i sole.
 *
 * Zmień każdy klucz tak, aby był inną, unikatową frazą!
 * Możesz wygenerować klucze przy pomocy {@link https://api.wordpress.org/secret-key/1.1/salt/ serwisu generującego tajne klucze witryny WordPress.org}
 * Klucze te mogą zostać zmienione w dowolnej chwili, aby uczynić nieważnymi wszelkie istniejące ciasteczka. Uczynienie tego zmusi wszystkich użytkowników do ponownego zalogowania się.
 *
 * @since 2.6.0
 */
define('AUTH_KEY',         'qU3GHTo~Y{X@sd%-8ax@6-nJ{o8t@-N[RTE|6sgRQUo+Z2OaPV&mD=^h3+@!`o%h');
define('SECURE_AUTH_KEY',  '83xS/iw2`opf^Bp)KhI7]vmYkK!&[5a$ut:J83tbfOkM%@#icA4(_G`K{XC@}NA?');
define('LOGGED_IN_KEY',    '{K(/?{uf-/x.u|YXVAF~V$BW6 dD7G]er=Bd4OwCs-Uq`{Ps[+Y/3|%F#|dr5nqK');
define('NONCE_KEY',        '+|yaN)rmQ+iqS,%cQ_(,?&CMe:E-)K_K-}V*|Nn=:&7x`wa+aH(g9kfbcd8WO,Ry');
define('AUTH_SALT',        '^JYytPg[OUSa{-s?e&+8P`nEGSPjN<76V4vP#V3RTwx< lep_tTSQENBO8V^Yz.X');
define('SECURE_AUTH_SALT', 's+&+ZiHtGmhpX3B*0OdbX]NbI|=-Q.vwaO:f.Co2<Vv`vhB] :X<9v4 @l[|.`k&');
define('LOGGED_IN_SALT',   'Wc_eZ,|)o+|N@F!3m9|-nV*Ri%dd4hn>zuL~%IAcBWeA.*YUWBqDbffa6VB &]*P');
define('NONCE_SALT',       'hE`jekc;9;n5T#IQ~9_,N3_yF%v96T,&-YWPzD`>O/^nO=5<kIPeVo|Q=f` `Ty`');

/**#@-*/

/**
 * Prefiks tabel WordPressa w bazie danych.
 *
 * Możesz posiadać kilka instalacji WordPressa w jednej bazie danych,
 * jeżeli nadasz każdej z nich unikalny prefiks.
 * Tylko cyfry, litery i znaki podkreślenia, proszę!
 */
$table_prefix  = 'wp_';

/**
 * Dla programistów: tryb debugowania WordPressa.
 *
 * Zmień wartość tej stałej na true, aby włączyć wyświetlanie
 * ostrzeżeń podczas modyfikowania kodu WordPressa.
 * Wielce zalecane jest, aby twórcy wtyczek oraz motywów używali
 * WP_DEBUG podczas pracy nad nimi.
 *
 * Aby uzyskać informacje o innych stałych, które mogą zostać użyte
 * do debugowania, przejdź na stronę Kodeksu WordPressa.
 *
 * @link https://codex.wordpress.org/Debugging_in_WordPress
 */
define('WP_DEBUG', false);

/* To wszystko, zakończ edycję w tym miejscu! Miłego blogowania! */

/** Absolutna ścieżka do katalogu WordPressa. */
if ( !defined('ABSPATH') )
	define('ABSPATH', dirname(__FILE__) . '/');

/** Ustawia zmienne WordPressa i dołączane pliki. */
require_once(ABSPATH . 'wp-settings.php');
//Disable File Edits
define('DISALLOW_FILE_EDIT', false);