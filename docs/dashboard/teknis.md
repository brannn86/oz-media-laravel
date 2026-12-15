# OZ Dashboard: catatan teknis

Untuk developer yang merawat dashboard. Panduan pemakaian ada di [panduan-pengguna.md](panduan-pengguna.md), yang juga tampil di dashboard (menu **Panduan**).

## Ringkasan

- Panel Filament ketiga di aplikasi `oz-media-laravel`: `App\Providers\Filament\DashboardPanelProvider` (id `dashboard`).
- Alamat: `DASHBOARD_DOMAIN` (produksi: `dashboard.ozmedianet.com`). Kalau kosong, dashboard ada di `/dashboard` pada host yang sama.
- Bahasa Indonesia saja, lewat middleware `UseIndonesian` (persistent, jadi permintaan Livewire juga ikut). Panel admin dan studio tetap berbahasa Inggris.
- Semua kode panel ada di `app/Filament/Dashboard/` (Resources, Pages, Widgets). Panel admin hanya membaca `app/Filament/{Resources,Pages,Widgets}`, jadi keduanya tidak saling tercampur.
- Tema memakai `resources/css/filament/admin/theme.css` milik admin. Papan Konten dan angka laporan dibangun dari komponen Filament (`x-filament::section`, `badge`, `link`) ditambah style inline, supaya tampil benar tanpa harus build ulang tema.

## Akses

- `User::canAccessPanel()` dibedakan per panel:
  - **dashboard** → `User::isDashboardUser()`: email berakhiran `@ozmedianet.com` **dan** punya peran `DashboardRole` (atau `dev`).
  - **admin/studio** → `User::isStaff()`: punya peran **selain** peran dashboard.
- `isStaff()` juga dipakai live chat (badge staf, bebas slow mode, tidak bisa dimoderasi). Pengguna yang hanya punya peran dashboard **bukan** staf di admin, studio, maupun chat.
- Tabel `users` juga berisi akun pendengar (listener). Mereka tidak punya peran, jadi tidak pernah bisa masuk panel mana pun.
- Undangan: `DashboardInvitation` memakai password broker `dashboard` (`config/auth.php`, berlaku 48 jam) dan halaman reset password milik panel dashboard. Reset dari halaman login dashboard juga memakai broker ini. Filament tidak mengirim link reset ke akun yang tidak boleh masuk panel.
- Pendaftaran mandiri tidak ada. Akun dibuat Head di menu **Pengguna** (`App\Filament\Dashboard\Resources\Users\UserResource`). Resource ini:
  - hanya menampilkan email `@ozmedianet.com` yang punya peran dashboard atau departemen;
  - menyinkronkan peran dashboard dan delegasi persetujuan **secara manual** (`UserResource::syncAccess()`), sehingga peran admin seseorang tidak tersentuh. `CheckboxList` dengan `->relationship('roles')` akan menghapusnya, jadi jangan dipakai di sini;
  - tidak menyediakan hapus akun. Menonaktifkan = mengosongkan peran.

## Peran dan izin

- `App\Enums\DashboardRole` berisi peran dan matriks izinnya: `permissions()`, `allPermissions()`, dan `approvalPermissions()` untuk delegasi.
- `Database\Seeders\DashboardSeeder` bersifat idempoten. Seeder ini membuat departemen Digital, izin, dan peran, memberi `dev` semua izin dashboard, dan secara lokal membuat satu akun uji per peran (`<peran>.test@ozmedianet.com`, password `password`).
- **Setelah mengubah matriks izin, jalankan:** `php artisan db:seed --class=DashboardSeeder`
- Izin yang dipakai:

| Izin | Arti |
|---|---|
| `ViewAny:ContentItem` | Membuka menu Konten (creator/designer hanya melihat milik sendiri) |
| `ViewAll:ContentItem` | Melihat konten semua orang |
| `Create/Update/Delete:ContentItem` | Membuat, mengubah konten siapa pun, menghapus |
| `QC:ContentItem` | Lolos QC dan Minta Perbaikan (Content Strategist dan Head) |
| `Approve:Rutin`, `Approve:Komersial`, `Approve:Event`, `Approve:Sensitif` | Menyetujui per jenis konten (bisa diberikan langsung ke orang = delegasi) |
| `Manage:DashboardUser` | Menu Pengguna |
| `Manage:Target` | Target & Kalender (Head) |
| `ViewAny:MonthlyReport` | Melihat laporan dan metrik |
| `Update:MonthlyReport` | Membuat dan mengubah draf laporan |
| `Submit:MonthlyReport` | Mengajukan laporan |
| `Approve:MonthlyReport` | Menyetujui atau mengembalikan laporan |
| `Manage:PlatformMetric` | Mengisi metrik platform |

Policy: `ContentItemPolicy` (termasuk `move` dan `approve`), `MonthlyReportPolicy` (`submit`, `approve`), dan `PlatformMetricPolicy`.

## Data

Semua tabel baru (migrasi aditif; tabel lama tidak diubah):

| Tabel | Isi |
|---|---|
| `departments`, `department_user` | Departemen dan anggotanya |
| `content_items` | Konten: field kalender SOP, jenis materi (`media_type`), brief komersial (`commercial_brief`, JSON), cek sebelum publikasi (`publish_checked_at/by`), PIC, approver, deadline, stage, link Drive dan postingan, FK opsional ke program/penyiar/event, `approval_requested_at`, `approved_at`, `approved_by` |
| `content_stage_logs` | Setiap perpindahan tahap: dari, ke, user, catatan, waktu |
| `platform_metrics` | Angka bulanan per akun (unik per bulan + akun) |
| `departments.settings` | Target dan tema harian yang diatur Head (JSON; null = angka SOP) |
| `productions` | Satu kegiatan produksi (SOP Tim Produksi Bab 4-2): brief, jadwal, lokasi/talent, hak penggunaan, folder arsip, PIC Produksi (opsional), FK opsional ke program/penyiar/event. `content_items.production_id` (nullable, `nullOnDelete`) menghubungkan turunannya |
| `monthly_reports` | Laporan bulanan (unik per departemen + bulan); `figures` = angka yang dibekukan saat diajukan |

Kolom `month` menyimpan tanggal 1 bulan itu, dengan cast `date:Y-m-d`. Cast `date` biasa diserialisasi sebagai string UTC, sehingga 1 November WIB terbaca 31 Oktober di form.

## Aturan alur kerja (di model, bukan di UI)

Semua aturan SOP ada di `App\Models\ContentItem::booted()` dan method-nya, jadi form, papan kanban, dan tes memakai aturan yang sama:

- `saving`:
  - Perubahan salah satu field `ContentItem::SUBSTANTIAL` saat tahap Publishing → kembali ke Approval.
  - Persetujuan hanya ada di Publishing/Evaluation; pindah ke tahap lain menghapusnya.
  - Masuk Publishing/Evaluation tanpa persetujuan → `ValidationException`.
  - Masuk Quality Control atau Approval tanpa `drive_url` → `ValidationException`.
  - Masuk Monitoring & Evaluasi tanpa `published_url` dan `publish_at`, atau tanpa `publish_checked_at` (Cek sebelum publikasi, `ContentItem::PUBLISH_CHECKLIST`, Bab 6-1) → `ValidationException`. Cek dihapus bersama persetujuan saat keluar dari Publishing/Evaluation; policy `checkPublish`: PIC atau `Update:ContentItem`, hanya di Publishing.
  - Konten Komersial lewat Content Brief tanpa field wajib `commercial_brief` (`ContentItem::COMMERCIAL_BRIEF`, Bab 3-4) → `ValidationException`.
  - Masuk Approval selain dari Quality Control (atau dari Publishing lewat perubahan substansial) → `ValidationException`.
  - Masuk Approval mengisi `approval_requested_at`.
- `created`/`updated`: menulis `content_stage_logs` dan mengirim email (PIC ditunjuk, perlu QC ke `qcReviewers()`: Content Strategist departemen atau Head kalau tidak ada, perlu persetujuan).
- `moveTo()`, `passQc()`, `requestQcFix()`, `approve()`, `requestRevision()`. `passQc()`/`requestQcFix()` mengecek policy `qc`, `approve()`/`requestRevision()` mengecek policy `approve`. Policy `move` ke Approval dari QC = policy `qc`.
- UI memakai `ContentItemActions` (Lolos QC, Minta Perbaikan, Setujui, Minta Revisi, Pindah tahap) di tabel, halaman edit, dan papan. Penolakan dari model tampil sebagai notifikasi merah, dan event Livewire `stage-changed` menyegarkan Riwayat tahap.

Produksi: `ProductionResource` dengan `VersionsRelationManager` (form = `ContentItemForm`, isian awal dari produksi kecuali link Drive). `ProductionPolicy` mengikuti izin konten; PIC Produksi boleh mengubah produksinya. Hubungkan/lepas turunan butuh `Update:ContentItem`, dicek di action-nya sendiri karena Filament tidak memakai policy untuk associate pada has-many.

Output mingguan: widget `WeeklyOutput` menghitung konten departemen per platform yang **pertama kali** masuk Publishing dalam minggu (Senin–Minggu) atau bulan berjalan, sesuai periode targetnya. Target = `Department::platformTarget()`: isian Head di `departments.settings`, atau `ContentPlatform::target()` (angka awal SOP Bab 6-2).

Target & Kalender (`TargetSettings`, izin `Manage:Target`, hanya Head): menyimpan `targets`, `versions_target`, dan `day_themes` di `departments.settings` (JSON, null = angka SOP). `Department::DAY_THEMES` dan `VERSIONS_TARGET` adalah angka awal SOP. Kalender Konten (`ContentCalendar`) mengelompokkan konten per hari menurut `publish_at`; konten tanpa `publish_at` dengan deadline minggu itu ditampilkan terpisah.

Waktu brief: `ContentItem::briefLeadWarning()` membandingkan hari kerja antara masuk Content Brief (dari log; kalau masih Planning, sekarang) dan `publish_at` (atau deadline) dengan `MediaType::briefLeadDays()` (video 7, desain 3). Hanya peringatan; berhenti setelah disetujui.

SLA: `ContentType::slaMinutes()` (rutin 240, komersial 480, event/sensitif `null`) dan `App\Support\WorkingHours` (Senin–Jumat 09.00–17.00 WIB, tanpa hari libur).

## Laporan bulanan

- `App\Support\MonthlyReportFigures::for($departmentId, $month)` menghitung dari `content_stage_logs`:
  - **diproduksi** = pertama kali masuk Approval bulan itu;
  - **lolos QC tanpa perbaikan** = dari yang diproduksi, yang tidak punya log `ContentItem::QC_FIX_NOTE` sebelum Approval pertama;
  - **dipublikasikan** = pertama kali masuk Publishing bulan itu (rinci per platform dan pilar);
  - **tepat waktu** = dipublikasikan ≤ deadline;
  - **SLA** = persetujuan (Approval → Publishing) bulan itu yang ≤ `WorkingHours::addMinutes(masuk Approval terakhir, SLA)`;
  - **turunan per produksi** = produksi dengan `scheduled_at` (atau `created_at` kalau kosong) di bulan itu, dan turunannya yang punya `approval_requested_at` (sudah dibuat, lewat QC);
  - **perlu revisi** = dari yang dipublikasikan, yang punya log `ContentItem::REVISION_NOTE` sebelum publish pertama;
  - **channels** = metrik platform + pertumbuhan followers (angka dan %) + ER per reach + rata-rata waktu tonton, mengikuti rumus SOP Tim Digital Bab 10-3.
- `MonthlyReport::submit()` mewajibkan tiga narasi (`REQUIRED_TO_SUBMIT`), membekukan angka ke kolom `figures`, dan mengirim email ke semua pemegang `Approve:MonthlyReport`. `returnForRevision()` mengosongkan `figures` lagi.
- Halaman cetak: route `filament.dashboard.monthly-reports.print` → `PrintMonthlyReportController` → `resources/views/dashboard/monthly-report-print.blade.php`. HTML biasa dengan CSS cetak A4; PDF dibuat lewat dialog cetak browser, tanpa paket tambahan.

## Email dan jadwal

- `ContentItemNotification`, `MonthlyReportNotification`, dan `DashboardInvitation` dikirim lewat antrean `mail` (`config('oz.queues.mail')`) dengan locale `id`, karena worker antrean berjalan dalam bahasa Inggris. Email untuk data yang sudah dihapus dibuang (`deleteWhenMissingModels`).
- `php artisan oz:content-deadlines` berjalan setiap hari pukul 08.00 WIB (`routes/console.php`) dan mengirim email ke PIC yang deadline kontennya besok.
- `php artisan oz:report-reminders` berjalan Senin–Jumat pukul 08.00 WIB (`ReportReminderNotification`): Senin = Weekly Performance Report dengan angka minggu lalu; hari kerja ke-1 = laporan bulanan dimulai; hari kerja ke-5 = batas, kalau laporan bulan lalu masih Draf. Penerima: pengguna dashboard di departemen itu dengan `Update:MonthlyReport` (Head, Analyst). Hari kerja dihitung `WorkingHours::nthWorkingDayOfMonth()`.
- **Antrean harus berjalan**: tanpa worker, email tidak terkirim.

## Menjalankan secara lokal

1. Postgres dan Valkey/Redis harus berjalan. Di Arch/Omarchy:
   `sudo pacman -S postgresql valkey`, `sudo -u postgres initdb -D /var/lib/postgres/data`, `sudo systemctl enable --now postgresql valkey`.
2. `createdb -h 127.0.0.1 -U postgres oz_media_laravel`, lalu `php artisan migrate` dan `php artisan db:seed`.
3. Di `.env`, set `MAIL_MAILER=log` supaya email masuk ke `storage/logs/laravel.log` dan tidak terkirim ke kotak surat @ozmedianet.com yang asli. Link undangan bisa diambil dari log tersebut.
4. `composer dev`, lalu buka http://127.0.0.1:8000/dashboard. Akun uji: `<peran>.test@ozmedianet.com` / `password` (misalnya `digital.head.test@ozmedianet.com`) dan `admin@ozmedianet.com` (dev).

Catatan: folder ini juga dipakai dari Windows. `node_modules` berisi binary native Linux dan Windows. Kalau `npm run build` gagal karena "Cannot find native binding", jalankan `npm ci` di OS yang sedang dipakai.

## Deploy ke produksi

1. **DNS**: A record `dashboard.ozmedianet.com` → IP VPS.
2. **nginx dan SSL** (aaPanel): tambahkan domain ke vhost `oz-media-laravel` (root `public/`) dan pasang SSL.
3. **`.env` produksi**: `DASHBOARD_DOMAIN=dashboard.ozmedianet.com`. `SESSION_DOMAIN=.ozmedianet.com` sudah dipakai admin dan studio.
4. Deploy seperti biasa (README → *Deploying to production*). Langkah yang penting untuk dashboard:
   ```
   php artisan migrate --force
   php artisan db:seed --class=DashboardSeeder --force
   npm ci && npm run build
   php artisan optimize
   php artisan filament:optimize
   php artisan queue:restart
   ```
5. Pastikan worker antrean (`oz-queue`) memproses antrean `mail` dan cron `schedule:run` berjalan.
6. **Akun pertama**: masuk ke dashboard sebagai `dev` (`admin@ozmedianet.com`), buka **Pengguna**, lalu undang Head (dan beri peran Management ke orang yang tepat; peran ini hanya bisa diberikan dev).
7. Periksa **DKIM/DMARC** ozmedianet.com supaya email undangan tidak masuk spam (SPF sudah `+a +mx`).

## Tes

```
php artisan test tests/Feature/Dashboard
```

Tes mencakup:
- pembatasan domain;
- akses panel (pendengar, domain lain, peran dashboard vs admin/studio);
- tidak ada publish tanpa persetujuan;
- persetujuan ulang setelah perubahan substansial;
- log tahap;
- hak menyetujui per jenis dan delegasi;
- SLA jam kerja;
- undangan;
- papan kanban;
- widget;
- pengingat deadline;
- perhitungan laporan, alur ajukan/setujui/kembalikan, dan halaman cetak.

Helper `dashboardUser(DashboardRole $role, ?string $email)` ada di `tests/Pest.php`.

## Batasan yang diketahui

Komentar `shortcut:` di kode menandai batasan berikut:

- **Hari libur nasional** belum dihitung dalam SLA, waktu brief, dan hari kerja ke-5 laporan bulanan (`WorkingHours`).
- **Lingkup departemen**: `ViewAll:ContentItem` melihat konten semua departemen. Batasi lewat `department_user` saat departemen kedua aktif (`ContentItem::scopeVisibleTo`).
- **Perhitungan laporan** memuat seluruh log departemen sampai akhir bulan. Cukup untuk ribuan konten; pindahkan ke agregasi SQL kalau mulai lambat (`MonthlyReportFigures`).
- Metrik platform berlaku untuk seluruh OZ, belum dipisah per stasiun (Bandung/Bali).

## Rencana berikutnya (README perencanaan, bagian 7)

- **v2** (sisa; produksi dan turunannya, kalender mingguan dengan tema harian, dan target yang bisa diubah sudah ada): log leads dan kampanye bersama Sales, bobot KPI dan skor (SOP Tim Digital Bab 10-4 sudah mengusulkan bobot 25/20/20/20/15; menunggu pengesahan).
- **v3**: departemen lain (pipeline Sales, KPI On Air); tarik data otomatis dari API IG/TikTok/YT hanya kalau input manual terasa berat.
