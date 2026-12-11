#!/usr/bin/env bash
# Prüft alle Anmeldewege gegen einen laufenden dockware-Container mit installiertem Plugin.
# Aufruf: tests/api-test.sh <container> <port>      z. B. tests/api-test.sh nfx2fa-67 18672
# Braucht im Container: Admin "admin"/"shopware", MySQL root/root, Mailcatcher auf Port 1080 (alles dockware-Standard).
# ACHTUNG: nur gegen Testshops. Das Skript leert die Tabelle nfx_admin_two_factor und legt einen Benutzer an.
set -u
C=$1; B=http://127.0.0.1:$2
PLUGIN=/var/www/html/custom/plugins/NfxAdminTwoFactor
FAIL=0; N=0

tok() { # user pass scope [otp] [bearer] -> Body + letzte Zeile HTTP-Status
  curl -s -m 30 -w '\n%{http_code}' -X POST "$B/api/oauth/token" -H 'Content-Type: application/json' ${5:+-H "Authorization: Bearer $5"} \
    -d "{\"grant_type\":\"password\",\"client_id\":\"administration\",\"scope\":\"$3\",\"username\":\"$1\",\"password\":\"$2\"${4:+,\"nfx_otp\":\"$4\"}}"
}
# Kurzform des Ergebnisses: "200", "400" oder "401 <kennung>"
res() { local r; r=$(tok "$@"); local s=${r##*$'\n'}; local k; k=$(grep -oE 'nfx-otp-[a-z-]+' <<<"$r" | sort | tail -1); echo "$s${k:+ $k}"; }
post() { curl -s -o /dev/null -w '%{http_code}' -X POST "$B/api/oauth/token" -H 'Content-Type: application/json' -d "$1"; }
token() { tok "$@" | grep -oE '"access_token":"[^"]+"' | cut -d'"' -f4; }
sql() { docker exec "$C" mysql -uroot -proot -h127.0.0.1 shopware -N -e "$1" 2>/dev/null; }
con() { docker exec "$C" sh -c "cd /var/www/html && bin/console $*"; }
mailcount() { docker exec "$C" curl -s localhost:1080/messages | grep -oE '"id":[0-9]+' | wc -l | tr -d ' '; }
mailcode() { local id; id=$(docker exec "$C" curl -s localhost:1080/messages | grep -oE '"id":[0-9]+' | tail -1 | cut -d: -f2); docker exec "$C" curl -s "localhost:1080/messages/$id.plain" | grep -oE '[0-9]{6}' | head -1; }
totp() { docker exec "$C" php -r 'require $argv[1]."/src/Auth/Totp.php"; echo Nfx\AdminTwoFactor\Auth\Totp::code($argv[2], intdiv(time(), 30) + (int) ($argv[3] ?? 0));' "$PLUGIN" "$SECRET" "${1:-0}"; }
wrong() { [ "$1" = 000000 ] && echo 111111 || echo 000000; }
check() { N=$((N+1)); if [ "$2" = "$3" ]; then printf '  ok   %2d  %-58s %s\n' "$N" "$1" "$3"; else FAIL=$((FAIL+1)); printf '  FAIL %2d  %-58s erwartet "%s", bekommen "%s"\n' "$N" "$1" "$2" "$3"; fi; }
reset() { sql "DELETE FROM nfx_admin_two_factor"; }
unlock() { sql "UPDATE nfx_admin_two_factor SET locked_until = NULL, failed_attempts = 0, lock_count = 0, totp_last_step = NULL"; }

echo "== $(con --version | head -1) =="
for t in totp-rfc6238 qrcode; do docker exec "$C" php -d zend.assertions=1 -d assert.exception=1 "$PLUGIN/tests/$t.php" || FAIL=$((FAIL+1)); done
con "user:create zwei --admin --email=zwei@example.com --firstName=Zwei --lastName=Test -p zweizwei99" >/dev/null 2>&1
reset

echo "-- Code per Mail"
m=$(mailcount)
check "falsches Passwort" "400" "$(res admin falsch write)"
check "  keine Mail" "$m" "$(mailcount)"
check "richtiges Passwort ohne Code" "401 nfx-otp-mail" "$(res admin shopware write)"
check "  Mail kommt" "$((m+1))" "$(mailcount)"
check "gleich noch einmal ohne Code (unter 60 s)" "401 nfx-otp-mail" "$(res admin shopware write)"
check "  keine zweite Mail" "$((m+1))" "$(mailcount)"
code=$(mailcode)
check "falscher Mail-Code" "401 nfx-otp-wrong-mail" "$(res admin shopware write "$(wrong "$code")")"
check "falsches Passwort mit richtigem Code" "400" "$(res admin falsch write "$code")"
check "user-verified ohne Code" "401 nfx-otp-mail" "$(res admin shopware user-verified)"
check "richtiger Mail-Code" "200" "$(res admin shopware write "$code")"
check "  Code nicht im Ereignisprotokoll (log_entry)" "0" "$(sql "SELECT COUNT(*) FROM log_entry WHERE context LIKE '%\"code\": \"$code\"%' OR context LIKE '%Anmeldecode $code%'")"
check "  Code nicht in var/log" "0" "$(docker exec "$C" sh -c "cat /var/www/html/var/log/*.log 2>/dev/null | grep -c -e 'Anmeldecode $code' -e '\"code\":\"$code\"'")"
check "derselbe Mail-Code noch einmal" "401 nfx-otp-wrong-mail-expired" "$(res admin shopware write "$code")"

reset; res admin shopware write >/dev/null; code=$(mailcode)
res admin shopware write "$code" >/dev/null & res admin shopware write "$code" >/dev/null & wait
check "zwei gleichzeitige Anfragen, derselbe Code: Hash ist weg" "NULL" "$(sql "SELECT IFNULL(mail_code_hash,'NULL') FROM nfx_admin_two_factor")"
reset; res admin shopware write >/dev/null; code=$(mailcode)
r1=$(mktemp); r2=$(mktemp); (res admin shopware write "$code" >"$r1") & (res admin shopware write "$code" >"$r2") & wait
check "  genau eine davon kommt durch" "1" "$(cat "$r1" "$r2" | grep -c '^200')"

reset; res admin shopware write >/dev/null; code=$(mailcode); w=$(wrong "$code")
for i in 1 2 3 4; do res admin shopware write "$w" >/dev/null; done
check "5. falscher Code sperrt" "401 nfx-otp-wrong-locked" "$(res admin shopware write "$w")"
check "richtiger Code während der Sperre" "401 nfx-otp-wrong-locked" "$(res admin shopware write "$code")"
m=$(mailcount)
check "neuer Code während der Sperre" "401 nfx-otp-wrong-locked" "$(res admin shopware write)"
check "  keine Mail" "$m" "$(mailcount)"
sql "UPDATE nfx_admin_two_factor SET locked_until = '2000-01-01'"
check "Sperre abgelaufen: neuer Code" "401 nfx-otp-mail" "$(res admin shopware write)"
check "  und Anmeldung" "200" "$(res admin shopware write "$(mailcode)")"

reset; res admin shopware write >/dev/null; code=$(mailcode); w=$(wrong "$code")
for i in 1 2 3; do res admin shopware write "$w" >/dev/null; done
sql "UPDATE nfx_admin_two_factor SET mail_code_expires = '2000-01-01'"; res admin shopware write >/dev/null
check "neuer Mail-Code setzt den Fehlerzähler nicht zurück" "3" "$(sql "SELECT failed_attempts FROM nfx_admin_two_factor")"

reset; docker exec -u root "$C" pkill -f mailcatcher; sleep 1
check "Mailversand kaputt" "401 nfx-otp-wrong-mail-failed" "$(res admin shopware write)"
check "  kein Code gespeichert" "NULL" "$(sql "SELECT IFNULL(mail_code_hash,'NULL') FROM nfx_admin_two_factor")"
docker exec -u root -d "$C" mailcatcher --ip=0.0.0.0; sleep 2

reset; con "system:config:set --json core.mailerSettings.disableDelivery true" >/dev/null 2>&1; m=$(mailcount)
check "Mailversand in Shopware abgeschaltet" "401 nfx-otp-wrong-mail-disabled" "$(res admin shopware write)"
check "  keine Mail" "$m" "$(mailcount)"
con "system:config:set --json core.mailerSettings.disableDelivery false" >/dev/null 2>&1

echo "-- Authenticator-App"
reset
SECRET=$(con "nfx:2fa:totp admin --issuer Testshop" | grep -oE 'secret=[A-Z2-7]+' | cut -d= -f2)
check "Befehl liefert Schlüssel (32 Zeichen)" "32" "${#SECRET}"
m=$(mailcount)
check "ohne Code" "401 nfx-otp-totp" "$(res admin shopware write)"
check "  keine Mail" "$m" "$(mailcount)"
check "falscher App-Code" "401 nfx-otp-wrong-totp" "$(res admin shopware write "$(wrong "$(totp)")")"
check "user-verified ohne Code und ohne Sitzung" "401 nfx-otp-totp" "$(res admin shopware user-verified)"
code=$(totp); T=$(token admin shopware write "$code")
check "richtiger App-Code liefert Token" "ja" "$([ -n "$T" ] && echo ja || echo nein)"
check "derselbe App-Code noch einmal" "401 nfx-otp-wrong-totp" "$(res admin shopware write "$code")"
check "Code aus dem Schritt davor (älter als der benutzte)" "401 nfx-otp-wrong-totp" "$(res admin shopware write "$(totp -1)")"
check "Passwort bestätigen mit eigener Sitzung" "200" "$(res admin shopware user-verified "" "$T")"
check "  mit eigener Sitzung, falsches Passwort" "400" "$(res admin falsch user-verified "" "$T")"
check "  eigene Sitzung, aber normaler Login" "401 nfx-otp-totp" "$(res admin shopware write "" "$T")"
check "  mit erfundenem Token" "401 nfx-otp-totp" "$(res admin shopware user-verified "" "eyJ0eXAiOiJKV1QiLCJhbGciOiJSUzI1NiJ9.e30.x")"
res zwei zweizwei99 write >/dev/null; T2=$(token zwei zweizwei99 write "$(mailcode)")
check "zweiter Benutzer meldet sich per Mail-Code an" "ja" "$([ -n "$T2" ] && echo ja || echo nein)"
check "  Passwort bestätigen mit Sitzung des ANDEREN Benutzers" "401 nfx-otp-totp" "$(res admin shopware user-verified "" "$T2")"

unlock; rm -f /tmp/nfx-burst.*; w=$(wrong "$(totp)")
for i in $(seq 1 12); do (res admin shopware write "$w" > "/tmp/nfx-burst.$i") & done; wait
check "12 falsche Codes gleichzeitig: höchstens 5 werden geprüft" "ja" "$([ "$(cat /tmp/nfx-burst.* | grep -c 'wrong-totp')" -le 4 ] && echo ja || echo nein)"
check "  danach gesperrt, auch mit richtigem Code" "401 nfx-otp-wrong-locked" "$(res admin shopware write "$(totp)")"
unlock
check "nach der Sperre: richtiger App-Code" "200" "$(res admin shopware write "$(totp)")"
sql "UPDATE nfx_admin_two_factor SET failed_attempts = 5, locked_until = NULL"
check "Zähler 5 ohne Sperrzeit (abgebrochene Anfrage): richtiger Code" "200" "$(res admin shopware write "$(totp 1)")"

echo "-- Integration, Notschalter, App entfernen"
AK=SWIA$(LC_ALL=C tr -dc 'A-Z0-9' </dev/urandom | head -c 22); SK=$(LC_ALL=C tr -dc 'a-zA-Z0-9' </dev/urandom | head -c 50)
curl -s -o /dev/null -X POST "$B/api/integration" -H "Authorization: Bearer $T" -H 'Content-Type: application/json' -d "{\"label\":\"nfx-test\",\"accessKey\":\"$AK\",\"secretAccessKey\":\"$SK\",\"admin\":true}"
check "Integration (client_credentials) ohne Code" "200" "$(post '{"grant_type":"client_credentials","client_id":"'"$AK"'","client_secret":"'"$SK"'"}')"
RT=$(unlock; tok admin shopware write "$(totp)" | grep -oE '"refresh_token":"[^"]+"' | cut -d'"' -f4)
check "Refresh-Token ohne Code" "200" "$(post '{"grant_type":"refresh_token","client_id":"administration","refresh_token":"'"$RT"'"}')"
docker exec "$C" sh -c 'echo "NFX_2FA_DISABLED=1" >> /var/www/html/.env.local'; con "cache:clear -q" >/dev/null 2>&1
check "Notschalter an: Anmeldung ohne Code" "200" "$(res admin shopware write)"
docker exec "$C" sh -c 'sed -i "/NFX_2FA_DISABLED/d" /var/www/html/.env.local'; con "cache:clear -q" >/dev/null 2>&1
check "Notschalter aus: Code wieder nötig" "401 nfx-otp-totp" "$(res admin shopware write)"
con "nfx:2fa:totp admin --remove" >/dev/null
check "App entfernt: wieder Code per Mail" "401 nfx-otp-mail" "$(res admin shopware write)"
check "Tabelle nicht über die API lesbar" "404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/api/nfx-admin-two-factor" -H "Authorization: Bearer $T")"
reset

echo "-- App-Einrichtung im Profil, Mailtext"
api() { # methode aktion [json] [token] -> "<status> <body>"
  local r; r=$(curl -s -m 30 -w '\n%{http_code}' -X "$1" "$B/api/_action/nfx-2fa/$2" -H "Authorization: Bearer ${4:-$T}" -H 'Content-Type: application/json' ${3:+-d "$3"})
  echo "${r##*$'\n'} $(sed '$d' <<<"$r" | head -c 400)"
}
reset; sql "UPDATE user SET first_name = '{{ 7*7 }}<b>' WHERE username = 'admin'"
res admin shopware write >/dev/null
id=$(docker exec "$C" curl -s localhost:1080/messages | grep -oE '"id":[0-9]+' | tail -1 | cut -d: -f2)
check "Vorname mit Twig-Code bleibt im Mailtext wörtlich" "ja" "$(docker exec "$C" curl -s "localhost:1080/messages/$id.plain" | grep -qF 'Hallo {{ 7*7 }}<b>,' && echo ja || echo nein)"
check "  und ist in der HTML-Mail maskiert" "ja" "$(docker exec "$C" curl -s "localhost:1080/messages/$id.html" | grep -qF 'Hallo {{ 7*7 }}&lt;b&gt;,' && echo ja || echo nein)"
sql "UPDATE user SET first_name = 'Admin' WHERE username = 'admin'"
T=$(token admin shopware write "$(mailcode)")
check "Status ohne App" '200 {"app":false}' "$(api GET status)"
check "ohne Anmeldung kein Zugriff" "401" "$(curl -s -o /dev/null -w '%{http_code}' -X POST "$B/api/_action/nfx-2fa/setup")"
IT=$(curl -s -X POST "$B/api/oauth/token" -H 'Content-Type: application/json' -d '{"grant_type":"client_credentials","client_id":"'"$AK"'","client_secret":"'"$SK"'"}' | grep -oE '"access_token":"[^"]+"' | cut -d'"' -f4)
check "Integration hat keinen Zugriff" "403" "$(api GET status '' "$IT" | cut -c1-3)"
r=$(api POST setup); SECRET=$(grep -oE '"secret":"[A-Z2-7]{32}"' <<<"$r" | cut -d'"' -f4)
check "Einrichtung liefert Schlüssel und QR-Code" "ja" "$([ -n "$SECRET" ] && grep -q 'svg xmlns' <<<"$r" && echo ja || echo nein)"
check "  gespeichert ist noch nichts" '200 {"app":false}' "$(api GET status)"
c=$(totp)
check "Aktivieren mit falschem Passwort" '400 {"error":"password"}' "$(api POST confirm '{"secret":"'"$SECRET"'","code":"'"$c"'","password":"falsch"}')"
check "Aktivieren mit falschem Code" '400 {"error":"code"}' "$(api POST confirm '{"secret":"'"$SECRET"'","code":"'"$(wrong "$c")"'","password":"shopware"}')"
check "Aktivieren mit zu kurzem Schlüssel" '400 {"error":"code"}' "$(api POST confirm '{"secret":"AAAAAAAA","code":"'"$c"'","password":"shopware"}')"
c=$(totp)
check "Aktivieren mit Code und Passwort" '200 {"app":true}' "$(api POST confirm '{"secret":"'"$SECRET"'","code":"'"$c"'","password":"shopware"}')"
check "  Anmeldung verlangt jetzt den App-Code" "401 nfx-otp-totp" "$(res admin shopware write)"
check "  der Code der Einrichtung meldet nicht mehr an" "401 nfx-otp-wrong-totp" "$(res admin shopware write "$c")"
check "  der nächste App-Code meldet an" "200" "$(res admin shopware write "$(totp 1)")"
res zwei zweizwei99 write >/dev/null; T2=$(token zwei zweizwei99 write "$(mailcode)")
check "anderer Benutzer sieht nur seinen eigenen Stand" '200 {"app":false}' "$(api GET status '' "$T2")"
check "anderer Benutzer kann die App nicht entfernen" '400 {"error":"password"}' "$(api POST remove '{"password":"shopware"}' "$T2")"
check "  App des ersten Benutzers ist noch da" '200 {"app":true}' "$(api GET status)"
check "Entfernen mit falschem Passwort" '400 {"error":"password"}' "$(api POST remove '{"password":"falsch"}')"
check "Entfernen mit Passwort" '200 {"app":false}' "$(api POST remove '{"password":"shopware"}')"
check "  wieder Code per Mail" "401 nfx-otp-mail" "$(res admin shopware write)"
unlock; api POST confirm '{"secret":"AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA","code":"000000","password":"shopware"}' >/dev/null
check "richtiges Passwort in der Profilkarte zählt nicht als Fehlversuch" "0" "$(sql "SELECT t.failed_attempts FROM nfx_admin_two_factor t JOIN user u ON u.id = t.user_id WHERE u.username = 'admin'")"
for i in 1 2 3 4; do api POST remove '{"password":"falsch"}' >/dev/null; done
check "5. falsches Passwort in der Profilkarte sperrt" '429 {"error":"locked"}' "$(api POST remove '{"password":"falsch"}')"
check "  auch die Anmeldung ist gesperrt" "401 nfx-otp-wrong-locked" "$(res admin shopware write)"
reset

echo "-- Wachsende Sperre, Mail bei Sperre"
lockmin() { sql "SELECT ROUND(TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), locked_until) / 60) FROM nfx_admin_two_factor t JOIN user u ON u.id = t.user_id WHERE u.username = 'admin'"; }
expire() { sql "UPDATE nfx_admin_two_factor SET locked_until = '2020-01-01 00:00:00'"; }
five() { local i w; w=$(wrong "$(totp)"); for i in 1 2 3 4 5; do res admin shopware write "$w" >/dev/null; done; }
lastmail() { local id; id=$(docker exec "$C" curl -s localhost:1080/messages | grep -oE '"id":[0-9]+' | tail -1 | cut -d: -f2); docker exec "$C" curl -s "localhost:1080/messages/$id.plain"; }
reset; SECRET=$(con "nfx:2fa:totp admin --issuer Testshop" | grep -oE 'secret=[A-Z2-7]+' | cut -d= -f2); m=$(mailcount)
w=$(wrong "$(totp)"); for i in $(seq 1 8); do (res admin shopware write "$w" >/dev/null) & done; wait
check "erste Sperre dauert 15 Minuten" "15" "$(lockmin)"
check "  genau eine Mail an den Benutzer, auch bei 8 gleichzeitigen Anfragen" "$((m+1))" "$(mailcount)"
check "  die Mail nennt die Dauer" "ja" "$(lastmail | grep -q 'für 15 Minuten gesperrt' && echo ja || echo nein)"
expire; five
check "zweite Sperre dauert 30 Minuten" "30" "$(lockmin)"
check "  wieder eine Mail" "$((m+2))" "$(mailcount)"
expire; five
check "dritte Sperre dauert 60 Minuten" "60" "$(lockmin)"
sql "UPDATE nfx_admin_two_factor SET lock_count = 15"; expire; five
check "Obergrenze: 24 Stunden" "1440" "$(lockmin)"
check "  die Mail nennt Stunden" "ja" "$(lastmail | grep -q 'für 24 Stunden gesperrt' && echo ja || echo nein)"
con "nfx:2fa:totp admin --unlock" >/dev/null
check "Befehl --unlock hebt die Sperre auf" "200" "$(res admin shopware write "$(totp)")"
five; expire
check "richtiger Code nach Ablauf der Sperre" "200" "$(res admin shopware write "$(totp 1)")"
check "  setzt die Sperrstufe zurück" "0" "$(sql "SELECT lock_count FROM nfx_admin_two_factor")"
T=$(token admin shopware write "$(totp 2)"); sql "UPDATE nfx_admin_two_factor SET failed_attempts = 4"
api POST confirm '{"secret":"AAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAA","code":"000000","password":"shopware"}' >/dev/null
check "richtiges Passwort im Profil beim 5. Versuch: keine Sperre, keine Stufe" "4 0 NULL" "$(sql "SELECT CONCAT(failed_attempts, ' ', lock_count, ' ', IFNULL(locked_until, 'NULL')) FROM nfx_admin_two_factor")"
reset

echo "== $N Prüfungen, $FAIL Fehler =="
exit $((FAIL > 0))
