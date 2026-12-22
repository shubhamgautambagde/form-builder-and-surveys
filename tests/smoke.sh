#!/usr/bin/env bash
# HTTP smoke: php -S on 1838 + curl cookie jars. Temp SQLite via env.
set -u
cd "$(dirname "$0")/.."
PORT=1838; BASE="http://127.0.0.1:$PORT/index.php"
TMP="$(mktemp -d)"; JAR="$TMP/cookies.txt"; JAR2="$TMP/anon.txt"
export APP_SQLITE_PATH="$TMP/demo.sqlite" APP_STORAGE_PRIVATE="$TMP/private"
mkdir -p "$TMP/private"
php -S 127.0.0.1:$PORT -t public >"$TMP/server.log" 2>&1 &
SRV=$!; trap 'kill $SRV 2>/dev/null; rm -rf "$TMP"' EXIT
sleep 1
PASS=0; FAIL=0
check(){ if echo "$2" | grep -q "$3"; then PASS=$((PASS+1)); echo "PASS $1"; else FAIL=$((FAIL+1)); echo "FAIL $1"; fi; }
csrf(){ grep -o 'name="_csrf" value="[^"]*"' | head -1 | sed 's/.*value="//;s/"//'; }

HOME=$(curl -s "$BASE?r=home"); check "home" "$HOME" "Build forms"
check "demo banner" "$HOME" "DEMO MODE"
REG=$(curl -s -c "$JAR" "$BASE?r=register"); T=$(echo "$REG"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&name=Smoke+Owner&email=smoke@example.com&password=password123" "$BASE?r=register"
DASH=$(curl -s -b "$JAR" "$BASE?r=dashboard"); check "register+dashboard" "$DASH" "Dashboard"
FORMS=$(curl -s -b "$JAR" "$BASE?r=forms"); T=$(echo "$FORMS"|csrf)
LOC=$(curl -s -b "$JAR" -c "$JAR" -o /dev/null -D - -d "_csrf=$T&title=Smoke+Form&description=Test&slug=smoke-form" "$BASE?r=forms" | grep -i '^Location:')
FORM_ID=$(echo "$LOC" | grep -o 'id=[0-9]*' | grep -o '[0-9]*')
check "form created" "$FORM_ID" "^[0-9]\+$"
BUILDER=$(curl -s -b "$JAR" "$BASE?r=builder&id=$FORM_ID"); T=$(echo "$BUILDER"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&form_id=$FORM_ID&type=text&label=Your+Name&required=1" "$BASE?r=field_add"
BUILDER=$(curl -s -b "$JAR" "$BASE?r=builder&id=$FORM_ID"); T=$(echo "$BUILDER"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null --data-urlencode "_csrf=$T" --data-urlencode "form_id=$FORM_ID" \
  --data-urlencode "type=dropdown" --data-urlencode "label=City" --data-urlencode "required=1" \
  --data-urlencode "options=Nagpur
Pune" "$BASE?r=field_add"
BUILDER=$(curl -s -b "$JAR" "$BASE?r=builder&id=$FORM_ID")
check "builder shows fields + live preview" "$BUILDER" "Live preview"
check "embed snippet present" "$BUILDER" "iframe"
T=$(echo "$BUILDER"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&form_id=$FORM_ID&title=Smoke+Form&description=Test&slug=smoke-form&status=published&allow_multiple=1&theme_color=%236d28d9&thank_you=Thanks+smoke" "$BASE?r=form_settings"
PUB=$(curl -s -c "$JAR2" "$BASE?r=f&slug=smoke-form")
check "public form unauthenticated" "$PUB" "Your Name"
F1=$(echo "$PUB" | grep -o 'name="f_[0-9]*"' | head -1 | grep -o '[0-9]*')
F2=$(echo "$PUB" | grep -o 'name="f_[0-9]*"' | sed -n 2p | grep -o '[0-9]*')
T=$(echo "$PUB"|csrf); RENDERED=$(echo "$PUB" | grep -o 'name="rendered_at" value="[0-9]*"' | grep -o '[0-9]*')
sleep 3 # time-trap
THANKS=$(curl -s -b "$JAR2" -c "$JAR2" -d "_csrf=$T&slug=smoke-form&rendered_at=$RENDERED&website=&f_$F1=Alice+Smoke&f_$F2=Nagpur" "$BASE?r=f")
check "public submit success" "$THANKS" "Thanks smoke"
INBOX=$(curl -s -b "$JAR" "$BASE?r=inbox&form_id=$FORM_ID")
check "submission in inbox" "$INBOX" "Alice Smoke"
CSV=$(curl -s -b "$JAR" "$BASE?r=export_csv&form_id=$FORM_ID")
check "CSV export contains submission" "$CSV" "Alice Smoke"
check "CSV header" "$CSV" "Your Name"
STATS=$(curl -s -b "$JAR" "$BASE?r=stats&form_id=$FORM_ID")
check "stats page" "$STATS" "Conversion"
T=$(curl -s -b "$JAR" "$BASE?r=dashboard" | csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T" "$BASE?r=logout"
LOGIN=$(curl -s -c "$JAR" "$BASE?r=login"); T=$(echo "$LOGIN"|csrf)
curl -s -b "$JAR" -c "$JAR" -o /dev/null -d "_csrf=$T&email=smoke@example.com&password=password123" "$BASE?r=login"
DASH2=$(curl -s -b "$JAR" "$BASE?r=dashboard"); check "logout+login" "$DASH2" "Submissions"
echo; echo "Smoke: $PASS passed, $FAIL failed"
[ "$FAIL" -eq 0 ]
