# Plan to Fix "Invalid Date" Issue in Activity and Contact History

## Problem Description
In the activity and contact history for BSX Express 2020 Co., Ltd., dates and times are not displaying correctly and instead show "Invalid Date".

## Root Cause
The issue is a mismatch between how dates are formatted in the PHP backend and how they're parsed in the JavaScript frontend:

1. The PHP backend in `prospect_followup_list.php` formats dates as "d/m/Y H:i" (e.g., "25/12/2024 15:30")
2. The JavaScript frontend in `prospect_customers.php` tries to parse this using `new Date(fu.followup_datetime)`, but JavaScript's Date constructor doesn't properly parse dates in the "d/m/Y H:i" format, resulting in "Invalid Date"

JavaScript's Date constructor works well with ISO format (YYYY-MM-DD) or US format (MM/DD/YYYY), but not with the DD/MM/YYYY format that's being returned by the PHP code.

## Solution Approach
The best approach is to modify the PHP backend to return dates in ISO format (YYYY-MM-DD HH:MM) which JavaScript can parse correctly. This is:
- More reliable as ISO format is universally recognized
- Simpler to implement
- Better for future compatibility and consistency

## Implementation Details

### 1. Modify `api/prospect_followup_list.php`

Change the date formatting code in lines 33-40 from:

```php
foreach ($followups as &$fu) {
    if (!empty($fu['followup_datetime'])) {
        // สร้าง object DateTime จาก string ที่ได้จาก DB
        $date = new DateTime($fu['followup_datetime']);
        // จัดรูปแบบเป็น "วัน/เดือน/ปี เวลา:นาที" เช่น 25/12/2024 15:30
        $fu['followup_datetime'] = $date->format('d/m/Y H:i');
    }
}
```

To:

```php
foreach ($followups as &$fu) {
    if (!empty($fu['followup_datetime'])) {
        // สร้าง object DateTime จาก string ที่ได้จาก DB
        $date = new DateTime($fu['followup_datetime']);
        // จัดรูปแบบเป็น ISO format (YYYY-MM-DD HH:MM) ที่ JavaScript สามารถอ่านได้
        $fu['followup_datetime'] = $date->format('Y-m-d H:i');
    }
}
```

This change will ensure that the dates are returned in a format that JavaScript can parse correctly.

### 2. No Changes Needed to JavaScript Code

The existing JavaScript code in `pages/prospect_customers.php` (line 488) should work correctly once the dates are in ISO format:

```javascript
const date = fu.followup_datetime ? new Date(fu.followup_datetime).toLocaleString('th-TH', { day: '2-digit', month: '2-digit', year: 'numeric', hour: '2-digit', minute: '2-digit' }).replace(',', '') : '-';
```

This code will:
1. Parse the ISO format date correctly with `new Date(fu.followup_datetime)`
2. Format it for display using Thai locale with `toLocaleString('th-TH', ...)`

## Testing Plan

After implementing the changes:

1. Open the prospect customers page
2. Click on the activity button for BSX Express 2020 Co., Ltd.
3. Verify that dates in the activity history are displayed correctly
4. Add a new activity and verify that the date is displayed correctly

## Additional Considerations

If there are other places in the application where dates are being formatted in a similar way (DD/MM/YYYY), they should also be updated to use ISO format for consistency and to prevent similar issues.