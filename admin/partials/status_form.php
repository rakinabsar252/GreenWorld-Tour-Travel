<?php
/**
 * Status dropdown + save button for one booking.
 * Expects: $sf_type ('tour'|'hotel'), $sf_id (int), $sf_status (string), $sf_return (page name)
 */
?>
<form method="POST" action="update_booking_status.php" class="status-form inline-form">
    <?php echo csrf_field(); ?>
    <input type="hidden" name="type" value="<?php echo e($sf_type); ?>">
    <input type="hidden" name="id" value="<?php echo (int)$sf_id; ?>">
    <input type="hidden" name="return" value="<?php echo e($sf_return); ?>">
    <select name="status" aria-label="Booking status">
        <?php foreach (booking_statuses() as $st): ?>
            <option value="<?php echo e($st); ?>" <?php echo $st === $sf_status ? 'selected' : ''; ?>><?php echo e(ucfirst($st)); ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="action-btn btn-confirm" title="Save status"><i class="fas fa-check"></i></button>
</form>
