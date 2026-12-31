<?php
/**
 * MANAGE EQUIPMENT controller - Laboratory Staff only.
 *
 * Page: /staff/equipment   View: app/views/staff/equipment.php
 * Covers: FR06 register/view/search/filter/edit, FR07 availability + current borrowers,
 *         FR08 availability is never edited here (the system works it out); UC06, UC07; NFR02/NFR04 security.
 * One record can hold several identical units: staff set Quantity and Damaged; on loan / reserved / available are worked out.
 */
class EquipmentController extends Controller
{
    // Choices for the Category and Condition drop-downs (change the list here if needed)
    const CATEGORIES = ['Electronics', 'Optics', 'Mechanical', 'Chemistry', 'Physics', 'Other'];
    const CONDITIONS = ['Good', 'Fair'];      // condition of the usable units (damaged units are counted in Damaged)
    const MAX_QUANTITY = 999;                 // most units one equipment record can hold
    const PER_PAGE = 10;   // rows shown per page


    /* =====================================================================
     * MANAGE EQUIPMENT PAGE - show list (+ Register / Edit form when requested)
     * ===================================================================== */

    public function index(?array $form = null): void
    {
        // Show the equipment table with filters; open the form for ?add=1, ?edit=ID, or after a failed save
        $this->requireRole(User::ROLE_STAFF);

        $model = new Equipment();
        (new Loan())->refreshoverdueStatus();     // so the Overdue filter and counts are up to date (FR18)

        // Filters from the URL (only accept known values)
        $q            = trim($_GET['q'] ?? '');
        $category     = in_array($_GET['category'] ?? '', self::CATEGORIES, true) ? $_GET['category'] : '';
        $availability = in_array($_GET['availability'] ?? '', ['Available', 'OnLoan', 'Reserved', 'Overdue', 'Damaged'], true) ? $_GET['availability'] : '';
        $page         = (int) ($_GET['page'] ?? 1);   // which page of results (1 = first)

        // Pagination: count the matching rows, then fetch only this page's rows
        $total = $model->countSearch($q, $category, $availability);
        $pager = paginate($total, $page, self::PER_PAGE);
        $items = $model->search($q, $category, $availability, $pager['perPage'], $pager['offset']);

        // Default: form closed
        $form = $form ?? ['open' => false, 'id' => 0, 'code' => '', 'name' => '', 'category' => '', 'quantity' => '1', 'damaged' => '0',
                          'condition' => 'Good', 'days' => '7', 'errors' => []];

        if ($form['open'] === false && isset($_GET['add'])) {
            $form['open'] = true;
        }
        if ($form['open'] === false && isset($_GET['edit'])) {
            $e = $model->findById((int) $_GET['edit']);
            if ($e) {
                $form = ['open' => true, 'id' => (int) $e['equipment_id'], 'code' => $e['equipment_code'],
                         'name' => $e['name'], 'category' => $e['category'], 'quantity' => (string) $e['quantity'],
                         'damaged' => (string) $e['damaged_qty'], 'condition' => $e['condition_status'],
                         'days' => (string) $e['default_loan_days'], 'errors' => [], 'registered_by' => equipment_registered($e),
                         'updated' => last_updated($e['updated_by_name'] ?? null, $e['updated_at'] ?? null)];
            }
        }
        // Edit form: show the units that are out now (read-only, worked out by the system)
        $form['in_use'] = '';
        if ($form['id'] > 0) {
            $e = $model->findById((int) $form['id']);
            $form['in_use'] = $e ? self::usageText($e) : '';
        }

        $this->view('staff/equipment', [
            'title'        => 'Manage Equipment',
            'crumb'        => 'Equipment',
            'active'       => 'equipment',
            'user'         => Auth::user(),
            'nextCode'     => $model->nextCode(),                // suggested code for a new item
            'items'        => $items,
            'holders'      => $model->holdersFor(array_column($items, 'equipment_id')),   // who has each item now (pop-up)
            'pager'        => $pager,
            'categories'   => self::CATEGORIES,
            'conditions'   => self::CONDITIONS,
            'maxQuantity'  => self::MAX_QUANTITY,
            'q'            => $q,
            'category'     => $category,
            'availability' => $availability,
            'form'         => $form,
            'success'      => flash('success'),
            'error'        => flash('error'),
        ], 'staff');
    }

    public static function usageText(array $e): string
    {
        // "3 available · 1 on loan · 1 damaged" (only the parts that are not zero; used by the list and the Edit form)
        $parts = [max(0, (int) $e['available_qty']) . ' available'];
        foreach (['on_loan_qty' => 'on loan', 'reserved_qty' => 'reserved', 'damaged_qty' => 'damaged'] as $key => $label) {
            if ((int) $e[$key] > 0) {
                $parts[] = (int) $e[$key] . ' ' . $label;
            }
        }
        return implode(' · ', $parts);
    }

    /* =====================================================================
     * MANAGE EQUIPMENT PAGE - save (register or edit)
     * ===================================================================== */

    public function save(): void
    {
        // Validate, check the code is unique and the unit numbers make sense, then insert or update (UC06)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/equipment');
        }

        $id         = (int) ($_POST['equipment_id'] ?? 0);
        $code       = trim($_POST['equipment_code'] ?? '');
        $name       = trim($_POST['name'] ?? '');
        $category   = $_POST['category'] ?? '';
        $quantityRaw = trim($_POST['quantity'] ?? '');
        $damagedRaw = trim($_POST['damaged_qty'] ?? '0');
        $condition  = $_POST['condition_status'] ?? '';
        $daysRaw    = trim($_POST['default_loan_days'] ?? '');

        // ---- server-side validation ----
        $errors = [];
        $model  = new Equipment();
        $existing = $id > 0 ? $model->findById($id) : null;
        if ($id > 0 && !$existing) {
            flash('error', 'That equipment item could not be found.');
            $this->redirect('staff/equipment');
        }

        if ($code === '' || strlen($code) > 30) {
            $errors['code'] = 'Please enter the equipment code (max 30 characters).';
        } elseif ($model->codeTaken($code, $id)) {
            $errors['code'] = 'This equipment code is already registered.';       // uniqueness (UC06 5a)
        }
        if ($name === '' || strlen($name) > 100) {
            $errors['name'] = 'Please enter the equipment name.';
        }
        if (!in_array($category, self::CATEGORIES, true)) {
            $errors['category'] = 'Please select a category.';
        }
        if (!in_array($condition, self::CONDITIONS, true)) {
            $errors['condition'] = 'Please select the condition.';
        }
        $days = filter_var($daysRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 365]]);
        if ($days === false) {
            $errors['days'] = 'Enter the loan period as a whole number of days (1-365).';   // UC06 4a
        }

        // Units: Quantity 1-999; Damaged 0 up to Quantity; and enough units left for the ones on loan or reserved now
        $quantity = filter_var($quantityRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_QUANTITY]]);
        $damaged  = filter_var($damagedRaw === '' ? '0' : $damagedRaw, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => self::MAX_QUANTITY]]);
        if ($quantity === false) {
            $errors['quantity'] = 'Enter the quantity as a whole number (1-' . self::MAX_QUANTITY . ').';
        }
        if ($damaged === false) {
            $errors['damaged'] = 'Enter the damaged units as a whole number (0 or more).';
        } elseif ($quantity !== false && $damaged > $quantity) {
            $errors['damaged'] = 'Damaged units cannot be more than the quantity.';
        }
        if ($existing && $quantity !== false && $damaged !== false && !isset($errors['damaged'])) {
            $out = (int) $existing['on_loan_qty'] + (int) $existing['reserved_qty'];
            if ($quantity - $damaged < $out) {
                $errors['quantity'] = $out . ' unit' . ($out === 1 ? ' is' : 's are') . ' on loan or reserved now, so quantity minus damaged must be at least ' . $out . '.';
            }
        }

        // ---- on errors: redisplay the form with what was typed ----
        $typed = ['open' => true, 'id' => $id, 'code' => $code, 'name' => $name, 'category' => $category, 'quantity' => $quantityRaw,
                  'damaged' => $damagedRaw, 'condition' => $condition, 'days' => $daysRaw, 'errors' => $errors,
                  'registered_by' => $existing ? equipment_registered($existing) : '',
                  'updated' => last_updated($existing['updated_by_name'] ?? null, $existing['updated_at'] ?? null)];
        if ($errors) {
            $this->index($typed);
            return;
        }

        // ---- soft duplicate warning (new items only): same name + category already exists ----
        // With quantity, more units of an item are added by editing it, so staff must confirm a second record on purpose.
        $confirmKey = sha1(mb_strtolower($name) . '|' . $category);        // confirmation only counts for THIS name + category
        if ($id === 0 && ($_POST['confirm_duplicate'] ?? '') !== $confirmKey) {
            $same = $model->findSameName($name, $category);
            if ($same) {
                $warning = $name . ' is already registered in ' . $category . ' as ' . $same['equipment_code'] . ' (quantity ' . (int) $same['quantity'] . ').'
                         . ' To add more units, cancel and edit that item. Do you still want to register it as a separate item?';
                $this->index($typed + ['warning' => $warning, 'confirm_key' => $confirmKey]);
                return;
            }
        }

        // ---- save ----
        if ($id > 0) {
            $model->update($id, $code, $name, $category, $quantity, $damaged, $condition, $days, (int) Auth::user()['id']);   // remember who edited the item
            flash('success', 'Equipment updated successfully.');
        } else {
            $model->create($code, $name, $category, $quantity, $damaged, $condition, $days, (int) Auth::user()['id']);   // remember who registered the item
            flash('success', 'Equipment registered successfully.');
        }
        $this->redirect('staff/equipment');   // back to the full list (the success message confirms the save)
    }

    /* =====================================================================
     * MANAGE EQUIPMENT PAGE - delete (only items that were never loaned)
     * ===================================================================== */

    public function delete(): void
    {
        // Delete one equipment item; refused when it has any loan history so past loan records stay complete
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/equipment');
        }

        $model = new Equipment();
        $item  = $model->findById((int) ($_POST['equipment_id'] ?? 0));

        if (!$item) {
            flash('error', 'That equipment item could not be found.');
        } elseif ($model->hasLoans((int) $item['equipment_id'])) {
            flash('error', 'Delete failed. This item has loan records and cannot be deleted.');
        } elseif ((int) $item['reserved_qty'] > 0) {
            flash('error', 'Delete failed. This item is reserved by a student. Cancel the reservation first.');
        } else {
            $model->delete((int) $item['equipment_id']);
            flash('success', 'Equipment deleted successfully.');
        }
        $this->redirect('staff/equipment');
    }

    /* =====================================================================
     * MANAGE EQUIPMENT PAGE - mark one damaged unit as repaired
     * ===================================================================== */

    public function repaired(): void
    {
        // One damaged unit is fixed: it goes back into the free units (the same as lowering Damaged Units by 1 in Edit)
        $this->requireRole(User::ROLE_STAFF);
        if (!verify_csrf()) {
            flash('error', 'Your session has expired. Please try again.');
            $this->redirect('staff/equipment');
        }

        $model = new Equipment();
        $item  = $model->findById((int) ($_POST['equipment_id'] ?? 0));

        if (!$item) {
            flash('error', 'That equipment item could not be found.');
        } elseif (!$model->markRepaired((int) $item['equipment_id'], (int) Auth::user()['id'])) {
            flash('error', 'This item has no damaged units.');
        } else {
            flash('success', '1 unit of ' . $item['name'] . ' was marked as repaired and can be lent again.');
        }
        $this->redirect('staff/equipment');
    }
}
