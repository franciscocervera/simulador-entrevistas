#!/usr/bin/env bash
set -euo pipefail
cd "$(dirname "$0")/.."

find src public tests -name '*.php' -print0 | xargs -0 -n1 php -l
node --check public/assets/js/app.js
php -d zend.assertions=1 -d assert.exception=1 tests/smoke.php

export OPENROUTER_API_KEY=test-local
export OPENROUTER_BASE_URL=http://127.0.0.1:8765
export OPENROUTER_CHAT_MODEL=openai/gpt-4.1-mini
export OPENROUTER_STT_MODEL=openai/whisper-large-v3-turbo
export OPENROUTER_TTS_MODEL=microsoft/mai-voice-2.1-flash
export OPENROUTER_TTS_VOICE_ES=es-MX-Valeria:MAI-Voice-2.1-Flash
export OPENROUTER_TTS_VOICE_EN=en-US-Olivia:MAI-Voice-2.1-Flash
logs=$(mktemp -d)
php -S 127.0.0.1:8765 -t tests tests/mock-openrouter.php >"$logs/mock.log" 2>&1 &
mock=$!
php -d upload_max_filesize=10M -d post_max_size=12M -S 127.0.0.1:8766 -t public >"$logs/app.log" 2>&1 &
app=$!
cleanup() {
    status=$?
    kill "$mock" "$app" 2>/dev/null || true
    if [ "$status" -ne 0 ]; then cat "$logs"/*.log; fi
    rm -rf "$logs"
}
trap cleanup EXIT
for port in 8765 8766; do
    for attempt in {1..30}; do
        if (echo >"/dev/tcp/127.0.0.1/$port") 2>/dev/null; then break; fi
        sleep 0.2
    done
    (echo >"/dev/tcp/127.0.0.1/$port") 2>/dev/null
done
kill -0 "$mock" "$app"
php tests/interview-flow.php
php tests/profile-flow.php
TEST_APP_URL=http://127.0.0.1:8766 python3 tests/http-flow.py
