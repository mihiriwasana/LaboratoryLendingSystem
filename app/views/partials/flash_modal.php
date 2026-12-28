<?php
/**
 * PARTIAL: centred Success / Warning pop-up.
 * app.js (section 11) moves the page's success / error message (the dismissible green or red alert) into this pop-up.
 * If JavaScript is off, the normal alert stays on the page, so the message is never lost.
 * Included by layouts/staff.php, layouts/admin.php and layouts/student.php.
 */
?>
<div class="modal fade" id="flashModal" tabindex="-1" aria-labelledby="flash-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered flash-dialog">
        <div class="modal-content">
            <div class="modal-body text-center">
                <div class="flash-icon flash-success" id="flash-icon">
                    <svg class="flash-svg" id="flash-svg-success" viewBox="0 0 24 24" aria-hidden="true"><path d="M5 12.5l4.5 4.5L19 7.5"/></svg>
                    <svg class="flash-svg d-none" id="flash-svg-warning" viewBox="0 0 24 24" aria-hidden="true"><path d="M12 6.5v7.5"/><circle cx="12" cy="17.6" r="0.6"/></svg>
                </div>
                <h2 class="flash-title" id="flash-title">Success!</h2>
                <p class="flash-message" id="flash-message"></p>
                <div class="d-flex justify-content-center flex-wrap gap-2">
                    <a href="#" id="flash-extra" class="btn btn-outline-secondary px-4 d-none"></a>
                    <button type="button" class="btn btn-brand px-5" id="flash-ok" data-bs-dismiss="modal">OK</button>
                </div>
            </div>
        </div>
    </div>
</div>
