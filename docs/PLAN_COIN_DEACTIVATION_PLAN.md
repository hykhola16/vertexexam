# Plan / Coin Deactivation Plan

Date: 2026-05-07

Purpose: safely deactivate old website-only or legacy plan/coin records without deleting historical payment data.

This document does **not** apply any changes.

## Scope

Candidate legacy records identified during audit:

### Old coin packs
- `starter-coins`
- `smart-coins`
- `power-coins`

### Review-required plan records
- any old premium plan records not part of the current featured website catalog

Current active launch catalog should remain:

### Website
- `premium-30-day-pack`
- `premium-90-day-pack`
- `premium-1-year-pack`
- `play-ai-30`
- `play-ai-100`

### Android Google Play mapping
- `premium_monthly`
- `ai_coin_30`
- `ai_coin_100`

## Safety Principles

1. Do not delete historical rows used by:
   - `payment_orders`
   - `payment_transactions`
   - `subscriptions`
   - `purchase_transactions`
   - `ai_coin_transactions`
2. Do not change prices or slugs of records already referenced in history
3. Prefer `is_active=false` over deletion
4. Hide from UI first, then deactivate
5. Validate on staging before production

## Safe Deactivation Sequence

### Step 1. Inventory references

Before touching any record, count references from:
- `payment_orders`
- `payment_transactions`
- `subscriptions`
- `ai_coin_transactions`

If a record has historical references:
- do not delete
- do not rename
- only consider `is_active=false`

### Step 2. Confirm UI no longer depends on them

Check:
- `app/Services/Payments/UpgradeCatalogService.php`
- `resources/views/payments/plans.blade.php`
- any admin pricing screens that might still expose old records

### Step 3. Prepare a safe migration

Create a new migration that only:
- sets `is_active=false` for approved old records
- optionally sets `is_featured=false`
- does not modify live launch records
- does not delete rows

Example intent only:

```php
DB::table('ai_coin_packs')
    ->whereIn('slug', ['starter-coins', 'smart-coins', 'power-coins'])
    ->update([
        'is_active' => false,
        'is_featured' => false,
        'updated_at' => now(),
    ]);
```

If old pricing plans are also approved for deactivation, apply the same pattern:

```php
DB::table('pricing_plans')
    ->whereIn('slug', [...approved old slugs...])
    ->update([
        'is_active' => false,
        'updated_at' => now(),
    ]);
```

## Staging Validation Checklist

After safe deactivation migration on staging:

1. Website billing page still shows only:
   - ₹99 monthly
   - ₹269 / 3 months
   - ₹999 yearly
   - ₹29 / 30 coins
   - ₹79 / 100 coins
2. Historical orders still render correctly
3. Historical transactions still resolve pack/plan names
4. Admin pricing page can still display inactive records safely if needed
5. Google Play backend mappings still resolve correctly

## Rollback Plan

If deactivation causes any issue:

1. Do not restore by deleting anything
2. Run a rollback migration or hotfix migration that sets:
   - `is_active=true`
   - `is_featured` as needed
3. Rebuild config/view caches

## Approval Gate Before Applying

Do not apply deactivation until all are confirmed:

1. Historical references have been inventoried
2. UI no longer depends on old records
3. Safe migration is reviewed
4. Staging validation plan is approved
5. Rollback migration is prepared
