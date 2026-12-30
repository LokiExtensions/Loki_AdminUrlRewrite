%title: Manage URL rewrites with native grid parity
%status: pending
---

**As a** Magento administrator,
**I want to** manage URL rewrites through a Loki grid with native Magento behavior,
**So that** navigation, validation and saved views remain familiar.

## Acceptance Criteria

### when-opening-the-listing

**Given** identical fixtures and the same administrator's default view,
**When** I open the native and Loki URL Rewrites listings,
**Then** their row IDs, total, columns and available actions agree,
**And** neither listing provides keyword search.

### when-creating-a-rewrite

**Given** permission to manage URL rewrites,
**When** I use the Loki create button and save a valid rewrite through the native form,
**Then** Magento stores the rewrite and returns me to the Loki listing with its success message.

### when-editing-a-rewrite

**Given** an existing editable rewrite in the Loki listing,
**When** I open its native edit form and save a valid change,
**Then** the changed value is persisted and I return to the Loki listing.

### when-deleting-a-rewrite

**Given** an existing rewrite opened from Loki,
**When** I confirm its native delete action,
**Then** only that rewrite is deleted and I return to the Loki listing.

### when-cancelling-a-native-form

**Given** I opened a create or edit form from Loki and have unsaved changes,
**When** I cancel or use the form's return/back action,
**Then** I return to the Loki listing without persisting those changes.

### when-filtering-text-store-and-redirect-type

**Given** rewrites across multiple stores and redirect types with distinct request and target paths,
**When** I apply each available text, store or redirect filter and combinations of them,
**Then** the Loki row IDs and total match the native listing for those filters.

### when-filtering-ranges

**Given** fixtures on, below and above the boundaries of a supported range filter,
**When** I apply lower-only, upper-only and bounded ranges,
**Then** boundary inclusion and matching IDs agree with the native listing.

### when-resetting-filters

**Given** multiple active filters,
**When** I reset the filters,
**Then** the default result set and total are restored without stale filter values.

### when-sorting-and-paging

**Given** more results than one page and deterministic sort fixtures,
**When** I change sort column/direction, page number and page size,
**Then** row order, page membership and totals match the native listing,
**And** no matching rows are lost or duplicated when traversing the result pages.

### when-changing-column-visibility-and-bookmarks

**Given** an administrator's default view,
**When** I change column visibility and save a named view with filters and sorting, then reload or open the native listing,
**Then** that administrator's shared listing bookmark restores the saved settings,
**And** resetting or deleting the view restores the native default behavior.

### when-another-administrator-opens-the-listing

**Given** administrator A saved a custom view and administrator B has independent listing settings,
**When** B opens or changes the Loki listing,
**Then** A's view neither overwrites B's settings nor changes as a side effect of B's actions.

### when-saving-valid-inline-edits

**Given** an editable rewrite,
**When** I save supported request-path, target-path and redirect-type inline changes,
**Then** the native controller persists the values and the grid displays them after reload.

### when-saving-an-empty-required-inline-value

**Given** an editable rewrite with valid saved paths,
**When** I attempt to save an empty required path,
**Then** the grid displays validation feedback and the saved record remains unchanged.

### when-saving-a-duplicate-inline-path

**Given** two rewrites in the same store,
**When** I change one request path to conflict with the other,
**Then** Magento rejects the change with visible feedback and neither record is overwritten.

### when-saving-an-invalid-inline-redirect

**Given** an existing rewrite,
**When** I submit an unsupported redirect value,
**Then** server-side validation rejects the change and the saved redirect remains unchanged.

### when-deleting-selected-rows

**Given** selected and unselected rewrites in the filtered result,
**When** I confirm Delete for the selection,
**Then** only selected IDs are deleted and the success count matches the database change.

### when-deleting-all-filtered-rows

**Given** filtered rewrites spanning multiple pages and other rewrites outside the filter,
**When** I select all matching rows and confirm Delete,
**Then** all matching rows across pages are deleted and nonmatching rows remain.

### when-deleting-all-except-exclusions

**Given** a select-all filtered selection with explicitly excluded IDs,
**When** I confirm Delete,
**Then** excluded and nonmatching rows remain and only the remaining matching IDs are deleted.

### when-cancelling-bulk-delete

**Given** a selected-row or select-all deletion,
**When** I cancel its confirmation,
**Then** no rewrite is deleted.
