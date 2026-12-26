<?php
/**
 * Package form used by "Add New Package" and by the Edit modal.
 * Expects: $pkg (array|null) - existing package row when editing.
 */
$isEdit = !empty($pkg);
$v = fn($key, $default = '') => e($pkg[$key] ?? $default);
?>
<form method="POST" action="packages.php" enctype="multipart/form-data">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="<?php echo $isEdit ? 'update_package' : 'add_package'; ?>" value="1">
    <?php if ($isEdit): ?>
        <input type="hidden" name="package_id" value="<?php echo (int)$pkg['package_id']; ?>">
        <?php /* The slot count this form displayed. If it is unchanged on save, the server keeps the CURRENT
                 slots (customers may have booked since the form was opened) instead of overwriting them. */ ?>
        <input type="hidden" name="slots_seen" value="<?php echo (int)$pkg['available_slots']; ?>">
    <?php endif; ?>

    <div class="form-row">
        <div class="form-group">
            <label>Package Title *</label>
            <input type="text" name="title" required maxlength="150" value="<?php echo $v('title'); ?>"
                   placeholder="e.g., Beach Holiday Package">
        </div>
        <div class="form-group">
            <label>Destination *</label>
            <input type="text" name="destination" required maxlength="150" value="<?php echo $v('destination'); ?>"
                   placeholder="e.g., City, Country">
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label>Duration *</label>
            <input type="text" name="duration" required maxlength="50" value="<?php echo $v('duration'); ?>"
                   placeholder="e.g., 3 Days 2 Nights">
        </div>
        <div class="form-group">
            <label>Available Slots * <small>(seats still open)</small></label>
            <input type="number" name="available_slots" required min="0" step="1"
                   value="<?php echo $v('available_slots', '20'); ?>">
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label>Price per Traveler (৳) *</label>
            <input type="number" name="price" required step="0.01" min="0.01" value="<?php echo $v('price'); ?>">
        </div>
        <div class="form-group">
            <label>Original Price (৳) <small>(optional, shown struck-through)</small></label>
            <input type="number" name="original_price" step="0.01" min="0" value="<?php echo $v('original_price'); ?>">
        </div>
    </div>

    <div class="form-row">
        <div class="form-group">
            <label>Travel Window Start</label>
            <input type="date" name="start_date" value="<?php echo $v('start_date'); ?>">
        </div>
        <div class="form-group">
            <label>Travel Window End</label>
            <input type="date" name="end_date" value="<?php echo $v('end_date'); ?>">
        </div>
    </div>

    <div class="form-group">
        <label>Description</label>
        <textarea name="description" rows="4" placeholder="Describe the package"><?php echo $v('description'); ?></textarea>
    </div>

    <div class="form-group">
        <label>Highlights <small>(comma separated)</small></label>
        <textarea name="highlights" rows="2" maxlength="500"
                  placeholder="Boat safari, Wildlife spotting, Local market"><?php echo $v('highlights'); ?></textarea>
    </div>

    <div class="form-group">
        <label>Package Image <small>(JPG, PNG or WebP, max 2 MB)</small></label>
        <?php if ($isEdit && !empty($pkg['image'])): ?>
            <div class="current-image"><img src="../<?php echo e(image_url($pkg['image'])); ?>" alt=""> <span>Current image - upload a new file to replace it.</span></div>
        <?php endif; ?>
        <input type="file" name="image_file" accept="image/jpeg,image/png,image/webp">
        <label style="margin-top:8px;font-weight:400;"><small>Or use an existing image path:</small></label>
        <input type="text" name="image" maxlength="255" value="<?php echo $v('image'); ?>" placeholder="e.g., images/i2.jpg">
    </div>

    <div class="form-row">
        <div class="form-group">
            <label>Status</label>
            <select name="status">
                <option value="active"   <?php echo ($pkg['status'] ?? 'active') === 'active' ? 'selected' : ''; ?>>Active (visible to users)</option>
                <option value="inactive" <?php echo ($pkg['status'] ?? '') === 'inactive' ? 'selected' : ''; ?>>Inactive (hidden)</option>
            </select>
        </div>
    </div>

    <button type="submit" class="btn btn-primary">
        <i class="fas fa-<?php echo $isEdit ? 'save' : 'plus'; ?>"></i>
        <?php echo $isEdit ? 'Update Package' : 'Add Package'; ?>
    </button>
</form>
