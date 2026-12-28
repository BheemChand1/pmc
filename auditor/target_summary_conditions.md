# Target and Summary Conditions Sheet

## 1. Target Entry Rules

- Target is saved day-wise in `pmc_cleanliness_target_daily`.
- Each record is for one `station_id`, one `target_date`, and one `parameter_id`.
- If a target is not changed on a later day, the latest previous target is carried forward in the summary.
- The target page can be opened for a specific date and should be updated only when the target changes.

## 2. Parameter Type Rules

- `floating`
  - Only one target value is needed.
  - The work can be done in any shift.
  - Shift-wise target boxes are disabled.
- `non_floating`
  - Target is shift-wise.
  - The work must be counted only in the same shift where the target is assigned.
  - If it is assigned to Shift 1 and completed in Shift 2, it is not counted for Shift 1.

## 3. Summary Carry-Forward Rules

- Summary uses the latest target on or before each day of the month.
- Example:
  - Target entered on 1-Apr applies until a new target is entered.
  - Target entered on 4-Apr replaces the earlier one from 4-Apr onward.
  - Target entered on 6-Apr replaces the earlier one from 6-Apr onward.
- So the monthly report is not limited to only the dates where a target was directly saved.

## 4. Work Done Qty Rule

- In `pmc_cleanliness_report`, the column `work_done_qty` is used when the user marks `value = 0` but still completes partial work.
- If `value = 1`, the row is treated as fully done.
- If `value = 0` and `work_done_qty > 0`, partial credit is calculated using:

$$
\text{partial achievement} = \frac{\text{work\_done\_qty}}{\text{target work qty sqft}}
$$

- The value is capped at `1.0`.

## 5. Summary Calculation Rules

### Floating parameters

- Monthly target = sum of carried-forward floating targets for the month.
- Monthly achievement = sum of achieved values across all shifts.
- Final score:

$$
\text{Final Score} = \min\left(100, \frac{\text{Achievement}}{\text{Target}} \times 100\right)
$$

### Non-floating parameters

- Monthly target = sum of shift-wise carried-forward targets.
- Monthly achievement is counted per shift only.
- Each shift uses:

$$
\text{counted achievement} = \min(\text{actual shift achievement}, \text{shift target})
$$

- If a target is in Shift 1, work done in Shift 2 or Shift 3 is not counted for that target.

## 6. Weightage Formula

- Weightage achieved per parameter:

$$
\text{Weightage Achieved} = \text{Final Score} \times \frac{\text{Parameter Weightage}}{100}
$$

- Monthly final score:

$$
\text{Monthly Final Score} = \sum \text{Weightage Achieved of all parameters}
$$

## 7. Practical Example

- Target on 1-Apr = 400000
- Work done on 1-Apr = 350000
- `value = 0`

Then partial achievement is:

$$
\frac{350000}{400000} = 0.875 = 87.5\%
$$

So the row is not ignored; it gets partial credit.

## 8. Short Reminder

- Update target only when it changes.
- Summary will carry the last target forward.
- Floating = any shift.
- Non-floating = shift-specific.
- `work_done_qty` helps calculate partial achievement when the task is not fully completed.
