<?php
$flashError = \App\Core\Session::getFlash('error');
$flashSuccess = \App\Core\Session::getFlash('success');
$flashErrors = \App\Core\Session::getFlash('errors');
?>
<?php if (is_string($flashError) && $flashError !== ''): ?>
    <div class="alert alert-error" role="alert"><?= e($flashError) ?></div>
<?php endif; ?>
<?php if (is_string($flashSuccess) && $flashSuccess !== ''): ?>
    <div class="alert alert-success" role="status"><?= e($flashSuccess) ?></div>
<?php endif; ?>
<?php if (is_array($flashErrors) && $flashErrors !== []): ?>
    <div class="alert alert-error" role="alert">
        <ul>
            <?php foreach ($flashErrors as $messages): ?>
                <?php foreach ((array) $messages as $message): ?>
                    <li><?= e((string) $message) ?></li>
                <?php endforeach; ?>
            <?php endforeach; ?>
        </ul>
    </div>
<?php endif; ?>
