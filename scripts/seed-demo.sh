#!/usr/bin/env bash
# 데모 콘텐츠 시드 (TASK-0303): 무료 특강 코스 3개 + 단색 썸네일
# 멱등 — sv_video_url 메타가 있는 courses가 이미 있으면 스킵
set -euo pipefail
cd "$(dirname "$0")/.."
wp() { docker compose exec -T wpcli wp "$@"; }

if wp post list --post_type=courses --meta_key=sv_video_url --format=count 2>/dev/null | grep -qE '[1-9]'; then
  echo "데모 코스 이미 존재 — 스킵"
else
  python3 - <<'PY'
import zlib, struct, os
os.makedirs('/tmp/svthumbs', exist_ok=True)
def png(path, w, h, rgb):
    raw = b''.join(b'\x00' + bytes(rgb)*w for _ in range(h))
    def chunk(t, d):
        return struct.pack('>I', len(d)) + t + d + struct.pack('>I', zlib.crc32(t+d))
    ihdr = struct.pack('>IIBBBBB', w, h, 8, 2, 0, 0, 0)
    open(path,'wb').write(b'\x89PNG\r\n\x1a\n' + chunk(b'IHDR', ihdr) + chunk(b'IDAT', zlib.compress(raw)) + chunk(b'IEND', b''))
png('/tmp/svthumbs/t1.png', 640, 360, (21,28,40))
png('/tmp/svthumbs/t2.png', 640, 360, (37,99,235))
png('/tmp/svthumbs/t3.png', 640, 360, (240,68,82))
PY
  TITLES=("주식 초보자를 위한 차트 읽기 입문" "실전 매매: 추세선과 지지·저항" "파생상품 리스크 관리 기초")
  LVLS=("초보 필독" "초급" "중급")
  DURS=("12:40" "18:05" "24:31")
  for i in 0 1 2; do
    PID=$(wp post create --post_type=courses --post_status=publish --post_title="${TITLES[$i]}" --porcelain)
    wp post meta update "$PID" sv_video_url "https://www.youtube.com/embed/aqz-KE-bpKQ?autoplay=1" >/dev/null
    wp post meta update "$PID" sv_level "${LVLS[$i]}" >/dev/null
    wp post meta update "$PID" sv_duration "${DURS[$i]}" >/dev/null
    docker cp "/tmp/svthumbs/t$((i+1)).png" stock-vod-wpcli-1:/tmp/t.png
    wp media import /tmp/t.png --post_id="$PID" --featured_image --porcelain >/dev/null
    echo "시드: ${TITLES[$i]} (id=$PID)"
  done
fi

# 리드마그넷용 샘플 PDF (TASK-0304) — 멱등
if ! wp option get sv_lead_pdf_url 2>/dev/null | grep -q http; then
  python3 - <<'PY'
pdf = b"""%PDF-1.4
1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj
2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj
3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 595 842]/Contents 4 0 R/Resources<</Font<</F1 5 0 R>>>>>>endobj
4 0 obj<</Length 90>>stream
BT /F1 24 Tf 72 720 Td (Stock VOD - Free PDF Sample) Tj 0 -40 Td (Demo lead magnet.) Tj ET
endstream
endobj
5 0 obj<</Type/Font/Subtype/Type1/BaseFont/Helvetica>>endobj
xref
trailer<</Root 1 0 R>>
%%EOF"""
open('/tmp/sample.pdf','wb').write(pdf)
PY
  docker cp /tmp/sample.pdf stock-vod-wpcli-1:/tmp/sample.pdf
  MID=$(wp media import /tmp/sample.pdf --title="무료 PDF 샘플" --porcelain)
  ATT=$(wp post meta get "$MID" _wp_attached_file)
  wp option update sv_lead_pdf_url "$(wp option get siteurl)/wp-content/uploads/$ATT" >/dev/null
  echo "시드: 무료 PDF (media id=$MID)"
fi

# 유료 데모 코스 + 커리큘럼 (TASK-0404) — 멱등
if ! wp post list --post_type=courses --meta_key=sv_paid --meta_value=1 --format=count 2>/dev/null | grep -qE '[1-9]'; then
  CID=$(wp post create --post_type=courses --post_status=publish --post_title="프리미엄 차트 마스터 클래스" --porcelain)
  wp post meta update "$CID" sv_paid 1 >/dev/null
  T1=$(wp post create --post_type=topics --post_status=publish --post_parent="$CID" --menu_order=1 --post_title="1장. 차트의 기본" --porcelain)
  T2=$(wp post create --post_type=topics --post_status=publish --post_parent="$CID" --menu_order=2 --post_title="2장. 실전 전략" --porcelain)
  mk_lesson() { # topic_id order title free duration
    L=$(wp post create --post_type=lesson --post_status=publish --post_parent="$1" --menu_order="$2" --post_title="$3" --porcelain)
    wp post meta update "$L" sv_video_url "https://www.youtube.com/embed/aqz-KE-bpKQ?autoplay=1" >/dev/null
    [ "$4" = "1" ] && wp post meta update "$L" sv_lesson_free 1 >/dev/null
    wp post meta update "$L" sv_duration "$5" >/dev/null
  }
  mk_lesson "$T1" 1 "캔들의 이해"     1 "08:12"
  mk_lesson "$T1" 2 "지지와 저항"     0 "14:30"
  mk_lesson "$T1" 3 "이동평균선 활용" 0 "11:05"
  mk_lesson "$T2" 1 "돌파 매매 전략"  0 "16:44"
  mk_lesson "$T2" 2 "손절 규칙 세우기" 0 "12:37"
  echo "시드: 유료 코스 + 커리큘럼 (id=$CID)"
fi

# 홈 페이지 본문: 히어로 → 금융 섹션 → 무료 특강 (DESIGN.md §6.1 순서)
HOME_ID=$(wp option get page_on_front)
wp post update "$HOME_ID" --post_content='[sv_hero]

[sv_market_section]

[sv_free_courses]'
echo "홈 페이지 본문 갱신 (id=$HOME_ID)"
