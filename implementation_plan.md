# NameIsNovel — Implementation Plan (YouTube MVP)

## ภาพรวม

ระบบเว็บไซต์นิยายแบบ **Integrated Member (VDO + Text)** สร้างด้วย PHP + MySQL บน InfinityFree
เริ่มด้วย **YouTube MVP** (ฝัง YouTube แทน Bunny.net) เพื่อประหยัดต้นทุน แล้วค่อย migrate ไปใช้
Private CDN ในอนาคต

> [!NOTE]
> มีไฟล์ฐานอยู่แล้ว 2 ไฟล์:
> - `nameisnovel_schema.sql` — ครบแล้ว 7 ตาราง (members, series, episodes, payments, watch_progress, gallery_images, admin_sessions)
> - `config.php` — ครบแล้ว: DB, Session, Auth helpers, CSRF, YouTube embed helper

---

## โครงสร้างโฟลเดอร์เป้าหมาย

```
/nameisnovel/
├── config.php                 ✅ มีแล้ว
├── nameisnovel_schema.sql     ✅ มีแล้ว
├── index.php                  🆕 หน้าแรก (Series list + hero banner)
├── login.php                  🆕 Login + Register
├── logout.php                 🆕
├── series.php                 🆕 หน้าเรื่อง (episode list)
├── episode.php                🆕 Player + Text Content (หัวใจหลัก)
├── pricing.php                🆕 แผนสมัครสมาชิก + QR PromptPay
├── payment.php                🆕 อัปโหลดสลิป
├── member/
│   ├── dashboard.php          🆕 Profile, สถานะ tier, ต่ออายุ
│   └── gallery.php            🆕 AI Gallery (Premium only)
├── admin/
│   ├── index.php              🆕 Dashboard + Stats
│   ├── episodes.php           🆕 จัดการตอน (CRUD)
│   ├── payments.php           🆕 อนุมัติสลิป
│   └── gallery.php            🆕 จัดการ AI Gallery
├── api/
│   ├── progress.php           🆕 AJAX บันทึก/ดึง progress
│   └── qr.php                 🆕 เจน PromptPay QR
├── includes/
│   ├── header.php             🆕 Navbar + Dark mode toggle
│   ├── footer.php             🆕
│   └── middleware.php         🆕 require_login / require_premium wrapper
├── assets/
│   ├── css/
│   │   ├── main.css           🆕 Design system + Dark mode
│   │   └── player.css         🆕 Video player + reader layout
│   └── js/
│       ├── darkmode.js        🆕
│       └── progress.js        🆕 Auto-save progress via AJAX
└── uploads/
    ├── covers/                📁 รูปปกนิยาย
    ├── slips/                 📁 สลิปโอนเงิน
    └── gallery/               📁 AI Art
```

---

## Open Questions

> [!IMPORTANT]
> **Q1: Tier ชื่อ** — ในตัวอย่างใช้ `free` / `premium` ในฐานข้อมูล แต่จะแสดงในหน้าเว็บว่า
> **"ศิษย์สายนอก"** / **"ศิษย์สายใน"** ใช่ไหม? หรือจะเพิ่ม Tier ที่ 3 เช่น "อาจารย์ใหญ่" ด้วย?

> [!IMPORTANT]
> **Q2: Video Provider** — MVP ใช้ **YouTube** (free, ซ่อน ID ฝั่ง server ได้) แต่ไม่มี
> Token Security แบบ Bunny.net จะ OK ไหม? หรืออยากกำหนด timeline migrate ไป Bunny.net เลย?

> [!IMPORTANT]
> **Q3: PromptPay QR** — ต้องการแค่ **Static QR** (เลข PromptPay + ยอดเงิน) หรือ
> **Dynamic QR** ที่ auto-verify เมื่อเงินเข้า (ต้องผูก API ธนาคาร)?

> [!NOTE]
> **Q4: Google/Line Login** — Feature Request ในโจทย์ แต่ต้องใช้ OAuth credentials
> จะเปิดในเฟสแรก หรือทำ Email/Password ก่อนแล้วค่อยเพิ่ม?

---

## Proposed Changes (เรียงตามลำดับ Build)

---

### Phase 0 — Foundation (ไฟล์ที่มีอยู่แล้ว)

#### ✅ EXISTING [`config.php`](file:///d:/Develop/Project/Nameis_novel/config.php)
ครบแล้ว ไม่ต้องแตะ — แค่เติม real credentials ตอน deploy

#### ✅ EXISTING [`nameisnovel_schema.sql`](file:///d:/Develop/Project/Nameis_novel/nameisnovel_schema.sql)
ครบแล้ว 7 ตาราง

---

### Phase 1 — Design System & Layout

#### [NEW] `assets/css/main.css`
- CSS Variables: Dark/Light theme tokens (สี, font, spacing)
- Typography: Google Fonts (Sarabun + Noto Serif Thai)
- Glassmorphism cards, gradient buttons
- Dark mode: `[data-theme="dark"]` selector
- Responsive grid

#### [NEW] `assets/js/darkmode.js`
- Toggle `data-theme` บน `<html>` + บันทึกลง `localStorage`

#### [NEW] `includes/header.php`
- Navbar: Logo, เมนู, Avatar + Tier Badge, Dark mode toggle
- แสดง countdown อายุสมาชิกใน navbar (ถ้า login แล้ว)

#### [NEW] `includes/footer.php`

---

### Phase 2 — Auth System

#### [NEW] `login.php`
- Form Login (email + password)
- Form Register (email, display_name, password)
- Validation + bcrypt verify
- เซต `$_SESSION['member_id']`
- CSRF protection (ใช้ `csrf_token()` / `csrf_verify()` จาก config.php)

#### [NEW] `logout.php`
- Destroy session + redirect

---

### Phase 3 — Content Pages

#### [NEW] `index.php`
- Hero Banner พร้อม CTA
- Grid รายการ Series (cover image, title, status badge)
- Progress indicator ถ้า login อยู่ ("อ่านต่อตอนที่ X")

#### [NEW] `series.php?slug=xxx`
- รายละเอียด Series (cover ใหญ่, description)
- รายการ Episode ทุกตอน พร้อม Lock icon บน Premium episode
- แสดง Tier ที่จำเป็น + ปุ่ม Upgrade

#### [NEW] `episode.php?id=xxx` ⭐ หน้าหลักสุด
- **Middleware check:** ถ้าตอนนั้น is_premium=1 และ member ไม่ใช่ premium → แสดง Preview + ปุ่มสมัคร
- **Video zone (บน):** YouTube iframe (ซ่อน video_id ฝั่ง PHP) หรือ Preview thumbnail
- **Text zone (ล่าง):** เนื้อหานิยาย Markdown/HTML
- **Progress:** Auto-save ผ่าน `api/progress.php` ทุกครั้งที่โหลดหน้า
- Navigation: ตอนก่อน / ตอนถัดไป

---

### Phase 4 — Payment System

#### [NEW] `pricing.php`
- Cards แผน 30/90/180 วัน พร้อมราคา
- ปุ่ม "สมัครแผนนี้" → ไป `payment.php?plan=30`

#### [NEW] `payment.php`
- แสดง QR Code PromptPay (เรียก `api/qr.php`)
- Form อัปโหลดสลิป (JPG/PNG ≤ 5MB)
- บันทึกลง `payments` table (status = pending)
- แจ้งว่า "Admin จะตรวจและอัปเกรด tier ภายใน X ชั่วโมง"

#### [NEW] `api/qr.php`
- รับ `plan_days` → ดึงราคาจาก `PLANS` config
- เจน PromptPay payload string → encode เป็น QR Image (ใช้ `endroid/qr-code` หรือ Google Chart API)
- คืน Base64 PNG

---

### Phase 5 — Member Zone

#### [NEW] `member/dashboard.php`
- แสดง profile, tier badge, วันหมดอายุ + progress bar
- รายการ Payment history
- ปุ่ม "ต่ออายุ"
- ดูตอนล่าสุดที่ดูค้างไว้

#### [NEW] `member/gallery.php` (Premium only)
- Grid รูป AI Art แบบ Masonry
- ปุ่ม Download (เฉพาะ Premium)
- ถ้าไม่ใช่ premium → Blur + ปุ่ม Upgrade

---

### Phase 6 — Admin Dashboard

#### [NEW] `admin/index.php`
- Auth check: `is_admin` flag (เพิ่ม column `is_admin TINYINT DEFAULT 0` ใน `members`)
- Stats: จำนวนสมาชิก, pending payments, ยอดขายรวม
- Chart ยอดนิยมแต่ละ Series (ใช้ Chart.js)

#### [NEW] `admin/episodes.php`
- ตาราง Episode ทุกตอน
- Form เพิ่ม/แก้ไข: Series, Episode No., Title, YouTube ID, Text Content, Cover Image, is_premium, published_at

#### [NEW] `admin/payments.php`
- รายการ Pending slips พร้อมรูปสลิป
- ปุ่ม Approve → อัปเดต `members.tier = 'premium'`, คำนวณ `tier_expires_at`
- ปุ่ม Reject + หมายเหตุ

#### [NEW] `admin/gallery.php`
- อัปโหลดรูป AI Art ใหม่ + ผูก Series
- จัดการ Caption, is_premium flag

---

### Phase 7 — Progress API & JS

#### [NEW] `api/progress.php`
- POST: `{episode_id}` → INSERT/UPDATE `watch_progress`
- GET: คืน last watched episode ของ member

#### [NEW] `assets/js/progress.js`
- เรียก `api/progress.php` ผ่าน `fetch()` ตอนโหลดหน้า episode
- Auto-save ทุก N วินาที (ถ้าอนาคตเพิ่ม video timestamp)

---

### Schema Minor Addition

```sql
-- เพิ่ม column is_admin ใน members (ยังไม่มีในไฟล์ปัจจุบัน)
ALTER TABLE members ADD COLUMN is_admin TINYINT(1) NOT NULL DEFAULT 0 AFTER tier_expires_at;

-- อัปเดต seed admin
UPDATE members SET is_admin = 1 WHERE email = 'admin@nameisnovel.com';
```

---

## Verification Plan

### Automated Checks
- `php -l *.php` lint ทุกไฟล์
- เปิดด้วย XAMPP/PHP built-in server แล้วทดสอบ manual ก่อน deploy

### Manual Test Checklist
| ✅ | Test Case |
|----|-----------|
| ☐ | Register + Login สำเร็จ |
| ☐ | Free member เข้า Premium episode → เห็น lock/preview |
| ☐ | Premium member เห็น Video + Text เต็ม |
| ☐ | อัปโหลดสลิป → Admin approve → Tier เปลี่ยนอัตโนมัติ |
| ☐ | หมดอายุ → auto-downgrade เป็น free |
| ☐ | Dark mode toggle + จำค่าหลัง refresh |
| ☐ | Admin ลบ/แก้ไข Episode |
| ☐ | Gallery ดูได้เฉพาะ Premium |
| ☐ | CSRF block ถ้า token ไม่ถูก |

---

## Timeline แนะนำ (เฟสสั้น)

| เฟส | งาน | ประมาณ |
|-----|-----|--------|
| 0 | Schema + Config (มีแล้ว) | ✅ Done |
| 1 | Design System + Layout | 1 วัน |
| 2 | Auth (Login/Register) | 1 วัน |
| 3 | Content Pages (Index, Series, Episode) | 2 วัน |
| 4 | Payment + QR | 1 วัน |
| 5 | Member Zone | 1 วัน |
| 6 | Admin Dashboard | 2 วัน |
| 7 | Polish + Deploy to InfinityFree | 1 วัน |

**รวม ~9 วัน** ถ้าทำทีละเฟส

