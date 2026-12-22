# Cyclemat Hostel — Backup & One-Click Restore Guide

**Hostel:** Cyclemat Hostel (Makerere Kikoni)  
**Contact:** Fatuma — 0774067242 / 0702368032  
**Backup Email:** `Fatumaalibarakadobo@gmail.com`

---

## Automated Gmail Backups

Every Friday at 21:00 (and anytime you click **Backup Now** in the dashboard or Settings), the system creates a compressed ZIP archive (`CyclematHostel_Backup_YYYY-MM-DD_HHMMSS.zip`) containing:
- The complete database (`database/database.sqlite` on SQLite setups, or `database/<db>.json` on MySQL/MariaDB setups)
- All uploaded media files (tenant photos, ID documents, and generated PDF receipts)
- A verification `manifest.json`

The ZIP archive is emailed automatically to **`Fatumaalibarakadobo@gmail.com`** and the latest 5 rolling archives are retained locally in `storage/app/backups/`.

---

## How to Restore on a Fresh Installation (One-Click Restore)

1. **Download your backup from Gmail:**
   - Sign in to **`Fatumaalibarakadobo@gmail.com`**.
   - Search for **`Cyclemat Hostel Cloud Backup`**.
   - Download the most recent `CyclematHostel_Backup_YYYY-MM-DD_HHMMSS.zip` attachment (or a raw `database.sqlite` file).

2. **Open the Restore Tool in Cyclemat Hostel:**
   - Log in to the Cyclemat Hostel Management System as Admin.
   - Go to **Settings** (`/settings`).
   - Scroll to **Restore Database from Backup (Gmail ZIP or SQLite)**.

3. **Upload & Restore:**
   - Click **Choose File** and select the downloaded `.zip` or `.sqlite` file.
   - Click **Restore Database Now** and confirm the prompt.

4. **What Happens Automatically:**
   - The system validates that the uploaded file is a genuine backup ZIP or SQLite 3 database.
   - A safety copy of the current database (`pre_restore_safety_YYYY-MM-DD_HHMMSS.*`) is saved in `storage/app/backups/` before any overwrite.
   - All tenants, rooms, payments, receipts, and media files are restored.
   - `php artisan migrate --force` runs automatically to ensure full schema compatibility without losing any restored data.
   - Application caches (`config`, `cache`, `view`) are cleared automatically.
