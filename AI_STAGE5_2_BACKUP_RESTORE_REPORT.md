# MAXONE OTA — Stage 5.2 Full Database Backup and Restore Verification

Date: 7 December 2026

## Result summary

**Backup and isolated restore verification succeeded.** The active `maxone_ota` database was read and dumped; no active row, schema, payment status, or order was changed. The dump was encrypted in memory before writing its only backup file. An isolated MariaDB fixture was restored and checked, then dropped.

| Required result | Status | Evidence |
|---|---|---|
| Full backup created | **PASS** | Complete `mysqldump` with single-transaction, quick, routines, triggers, events, hex-blob, and UTF-8 options; 55,070-byte plaintext dump encrypted before disk write |
| Encryption and ACL verified | **PASS** | Windows DPAPI CurrentUser; backup directory and backup file DACL explicitly restricted to the current Windows user |
| SHA-256 verified | **PASS** | On-disk backup hash re-read and matched the manifest; encrypted file decrypted successfully |
| Restore fixture | **PASS** | Restored into a distinct `maxone_ota_restore_fixture_*` database; no import to active database; fixture dropped after checks |
| Encrypted config readable | **PASS** | Restored `integration_settings` payload decrypted using the existing local key source; Sandbox mode confirmed and credential-shaped fields filtered |
| Active DB unaffected | **PASS** | Final metadata and order-status queries were read-only; totals/statuses match the pre-backup state |

## Active database inventory

- Database: `maxone_ota`
- Server: MariaDB `10.4.32-MariaDB`
- Default charset/collation: `utf8mb4` / `utf8mb4_unicode_ci`
- Base tables: **25**
- Views: **0**
- Triggers: **0**
- Stored routines: **0**
- Scheduled events: **0**
- Foreign-key column mappings: **18**
- Columns: **257**
- Index entries: **102**
- Estimated source data/index allocation: **409,600 / 688,128 bytes** (InnoDB allocation estimates)

The dump used `mysqldump --single-transaction --quick --routines --triggers --events --hex-blob --default-character-set=utf8mb4`. All active tables were InnoDB. The dump contained 25 table definitions and no `USE maxone_ota` or `CREATE DATABASE` statement, so the restore client was connected directly to the fixture database.

## Backup, encryption, ACL, and hash

- Encrypted backup: `C:\Users\itmax\AppData\Local\MAXONE-OTA\database-backups\maxone_ota_full_20261207T155922.dpapi`
- Size: **55,340 bytes**
- SHA-256: `821EE08B74D99B7F483A4CB8FAEA60B0A2B20BDB3CD02E0D28201129E48564D5`
- Manifest: `C:\Users\itmax\AppData\Local\MAXONE-OTA\database-backups\maxone_ota_full_20261207T155922.dpapi.manifest.json`
- Manifest SHA-256: `8F2DE3C8A43AEE8664209C60815F27726E7F0CA404D11AD4A33D9CDAD4759353`
- Encryption: Windows DPAPI `CurrentUser`. Encryption/decryption was tested with a 1 MiB fixture and the actual backup; the saved backup decrypted successfully under the current Windows profile.
- ACL: the backup directory, backup file, and manifest each have an explicit protected DACL with Full Control for only the current Windows user. No `Everyone`, `Authenticated Users`, `BUILTIN\Users`, Administrators, or SYSTEM access entries remain on those backup artifacts.
- C: is NTFS with approximately 69.8 GB free at inspection. BitLocker/encryption state could not be verified because the Windows volume-status query was denied/unavailable. The report therefore claims **file-level DPAPI encryption**, not drive encryption.
- The database password, `MAXONE_CONFIG_KEY`, plaintext dump, and payment credential values are not in the manifest or report. The dump plaintext existed only in process memory during backup/restore.

DPAPI `CurrentUser` is recoverable while the same Windows account/profile and its DPAPI master keys remain available. This is a local backup, not an off-device disaster-recovery copy; device failure or loss of the user profile can make it unavailable.

## Restore fixture verification

Fixture: `maxone_ota_restore_fixture_20261207160159`  
Status: restored, verified, and dropped after test.

| Check | Active source | Restored fixture | Result |
|---|---:|---:|---|
| Base tables | 25 | 25 | Match |
| Exact row counts across all base tables | Captured per table | Captured per table | Match |
| Columns | 257 | 257 | Match |
| Index entries | 102 | 102 | Match |
| Foreign-key column mappings/rules | 18 | 18 | Match |
| Views | 0 | 0 | Match |
| Triggers | 0 | 0 | Match |
| Routines | 0 | 0 | Match |
| Events | 0 | 0 | Match |
| Charset/collation | `utf8mb4` / `utf8mb4_unicode_ci` | Same | Match |
| Canonical schema-and-row-count SHA-256 | `af1171d64b260b1e4db1ae5da9aacfd7399511f7ac026cdb1d4430f28ed9883f` | Same | Match |

Restored `integration_settings.payment_config_encrypted` was present and successfully decrypted using the application's existing local key resolution (`config/.integration-key`). `MAXONE_CONFIG_KEY` was not set in the verifier process; the local key file was used. The restored settings still specify Sandbox. Credential-shaped DOKU fields were filtered before the config was returned; no credential values were emitted.

The local key file's ACL inspection found inherited access for `BUILTIN\Users` and `Authenticated Users` (including Modify access). Its value was not read, copied, or displayed, and its ACL was not changed because the PHP/Apache service identity and required runtime access must be confirmed before restricting it.

## Active database before/after

| Measure | Before backup/restore | After verification | Result |
|---|---:|---:|---|
| Room bookings | 16 | 16 | Unchanged |
| Restaurant orders | 2 | 2 | Unchanged |
| Room payment events | 0 | 0 | Unchanged |
| Restaurant payment events | 0 | 0 | Unchanged |
| Cancellation audit events | 18 | 18 | Unchanged |
| Cancellation batches | 1 | 1 | Unchanged |
| Remaining restore fixtures | 0 | 0 | Cleaned up |

Status aggregates remained: room `paid=5`, `pending=5`, `failed=6`; restaurant `pending=1`, `unknown=1`. All room bookings remained cancelled, and both restaurant orders remained fulfillment-cancelled. No payment state was changed.

No migration, order update, payment/refund request, DOKU transaction, or Git operation was performed.

## Remaining constraints and manual actions

1. Keep the DPAPI backup and its manifest under the same Windows user profile. This backup is not portable to another Windows account or host without a separately approved recovery plan.
2. Create and test an additional encrypted off-device copy before treating this as disaster-recovery ready. The current drive's BitLocker status was not verified.
3. Securely escrow the integration key separately from the database backup. Do not place the key or database password in an unencrypted file or this manifest.
4. Have the server owner identify the PHP/Apache service account, then review and restrict ACLs on `config/.integration-key` to only the application identity and authorized administrators. Do not remove service access before confirming the runtime identity.
5. Legacy DOKU data remains in the encrypted database payload. It was intentionally not removed in this task; cleanup requires a separately approved operation and a current backup.

## Final status

**FULL DATABASE BACKUP: CREATED.**  
**FILE ENCRYPTION, ACL, AND SHA-256: VERIFIED.**  
**ISOLATED RESTORE, SCHEMA/ROW COUNTS, AND CONFIG DECRYPTION: VERIFIED.**  
**OFF-DEVICE / CROSS-ACCOUNT RECOVERY: NOT VERIFIED.**
