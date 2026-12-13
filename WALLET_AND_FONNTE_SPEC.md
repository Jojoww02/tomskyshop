# Arsitektur Wallet Rupiah Bulat, Flow Atomik A–F, & Notifikasi WA Fonnte — TomSkyShop

Dokumen ini merangkum skema database integer (Rupiah bulat), diagram alur Mermaid, implementasi query atomik Flow A–F, checklist keamanan, dan integrasi WhatsApp Fonnte yang telah terpasang pada codebase TomSkyShop.

## 1. Skema Database (`BIGINT` Rupiah Bulat)
- **`buyers`**: `id`, `user_id` (unique FK -> `users`), `google_id` (unique), `name`, `email` (unique), `phone`, `avatar_url`, `balance` (`BIGINT` >= 0), `status` (`ACTIVE` | `SUSPENDED`), `failed_gift_card_attempts`, `gift_card_locked_until`.
- **`deposits`**: `id`, `deposit_code` (unique), `buyer_id`, `amount` (`BIGINT`), `unique_code` (`INT`), `final_amount` (`BIGINT`), `payment_method`, `sender_name`, `proof_url`, `status` (`PENDING` -> `APPROVED` | `REJECTED` | `EXPIRED` | `CANCELLED`), `approved_by`, `approved_at`, `rejected_at`, `digiflazz_saldo_snapshot` (`BIGINT`), `admin_notes`.
- **`digiflazz_deposits`**: `id`, `requested_by`, `bank` (`BCA`|`MANDIRI`|`BRI`|`BNI`), `owner_name`, `requested_amount` (`BIGINT`), `transfer_amount` (`BIGINT`), `notes` (berita transfer wajib Digiflazz), `rc`, `status` (`REQUESTED` | `FAILED` | `COMPLETED`), `raw_response`.
- **`gift_cards`**: `id`, `code` (unique), `amount` (`BIGINT`), `status` (`ACTIVE` -> `REDEEMED` | `EXPIRED` | `VOID`), `redeemed_by_buyer_id`, `redeemed_at`, `redeemed_ip`, `expires_at`, `created_by`, `notes`.
- **`transactions`**: `id`, `trx_code` (unique), `buyer_id`, `user_id`, `type` (`DEPOSIT` | `GIFT_CARD` | `ORDER_PAYMENT` | `ORDER_REFUND` | `ADMIN_CREDIT` | `ADMIN_DEBIT`), `direction` (`CREDIT` | `DEBIT`), `amount` (`BIGINT`), `balance_before` (`BIGINT`), `balance_after` (`BIGINT`), `flow_status`, `idempotency_key` (unique), `reference_type`, `reference_id`, `description`, `metadata`.
- **`audit_logs`**: `id`, `actor_user_id`, `buyer_id`, `action`, `target_type`, `target_id`, `amount` (`BIGINT`), `balance_before` (`BIGINT`), `balance_after` (`BIGINT`), `reason`, `old_values`, `new_values`, `ip_address`, `user_agent`, `created_at`.
- **`orders` (kolom tambahan)**: `buyer_id`, `buyer_phone`, `sell_price_rupiah` (`BIGINT`), `flow_status` (`WAITING_PAYMENT` -> `PAID` -> `PROCESSING_SUPPLIER` -> `SUCCESS` | `FAILED_SUPPLIER` -> `REFUNDED`), `refunded_at`, `wa_notifications_sent`.

## 2. Diagram Alur (Mermaid)

```mermaid
flowchart TD
    SSO["Flow F: Login Google SSO"] --> BuyerSync["Resolve User & Buyer (balance BIGINT)"]
    BuyerSync --> Action{"Pilih Transaksi"}

    Action -->|"Flow A: Deposit Manual"| DepPending["Buat Deposit (PENDING + Kode Unik)"]
    DepPending --> DepApprove["Admin Approve + Snapshot Cek Saldo Digiflazz"]
    DepApprove --> DepCredit["Atomik WHERE status=PENDING -> APPROVED + Tambah Saldo"]

    Action -->|"Flow B: Gift Card"| CheckRate{"Gagal < 5x & Turnstile Valid?"}
    CheckRate -->|"Tidak"| BlockGC["Tolak 422 / Lock 429 (15 Menit)"]
    CheckRate -->|"Ya"| ClaimGC["Atomik WHERE status=ACTIVE -> REDEEMED + Tambah Saldo"]

    Action -->|"Flow C: Bayar Order via Wallet"| Deduct["Server Hitung sellPrice + UPDATE buyers WHERE balance >= sellPrice"]
    Deduct -->|"Berhasil"| Paid["Order PAID + WA Fonnte Titik 2"]
    Action -->|"Bayar QRIS / PG"| Unpaid["Order WAITING_PAYMENT + WA Fonnte Titik 1"]
    Unpaid -->|"Callback Lunas"| Paid

    Paid --> Supplier["Tembak Digiflazz"]
    Supplier -->|"Sukses"| Done["flow_status = SUCCESS + WA Fonnte Titik 3 Sukses"]
    Supplier -->|"Gagal"| Refund["Flow D: Atomik WHERE flow_status != REFUNDED -> Kredit Saldo + WA Fonnte Titik 3 Gagal"]
```

## 3. Lokasi File Utama
- Migrasi Database: `database/migrations/2026_12_13_000018_create_wallet_system_and_audit_tables.php`
- Service Finansial Atomik (Flow A–E): `app/Services/WalletService.php`
- Service Digiflazz (`cek-saldo` & `/v1/deposit`): `app/Services/DigiflazzService.php`
- Service Notifikasi WhatsApp Fonnte + Helper `kirimWA()`: `app/Services/FonnteService.php`, `app/Support/helpers.php`
- Service Cloudflare Turnstile: `app/Services/TurnstileService.php`
- Service & Controller Google SSO (Flow F): `app/Services/GoogleSsoService.php`, `app/Http/Controllers/Auth/GoogleAuthController.php`
- Halaman Buyer Wallet & Gift Card: `resources/js/pages/wallet/index.tsx` (`/wallet`)
- Halaman Admin Wallet, Digiflazz Deposit, Gift Card, Audit & Tes Fonnte: `resources/js/pages/admin/wallet/index.tsx` (`/admin/wallet`)
- Automated Tests: `tests/Feature/WalletFlowsAndFonnteTest.php`
