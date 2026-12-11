<?php
$info = $_POST;
if (!isset($info['timezone']))
    $info += array(
        'backend' => null,
    );
if (isset($user) && $user instanceof ClientCreateRequest) {
    $bk = $user->getBackend();
    $uinfo = $user->getInfo();
    if (isset($uinfo['email']) && is_string($uinfo['email'])
            && Validator::is_email($uinfo['email'])) {
        if (!isset($_SESSION['_client']) || !is_array($_SESSION['_client']))
            $_SESSION['_client'] = array();

        $import = array(
            'token' => Misc::randCode(48),
            'backend' => $bk->getBkId(),
            'username' => $user->getUsername(),
            'email' => $uinfo['email'],
            'expires' => time() + 900,
        );
        $_SESSION['_client']['registration_import'] = $import;

        $info = array_merge($info, array(
            'backend' => $import['backend'],
            'username' => $import['username'],
            'import_token' => $import['token'],
        ));
    }
    else {
        // Without a provider email, use normal email-verified registration.
        unset($_SESSION['_client']['registration_import']);
        unset($_POST['backend'], $_POST['username'], $_POST['import_token']);
        $info['backend'] = null;
        unset($info['username'], $info['import_token']);
    }
}
$info = Format::htmlchars(($errors && $_POST)?$_POST:$info);

?>
<meta name="viewport" content="width=device-width, initial-scale=1">
<div id="register-page-wrapper">
    <div class="form-header-main">
        <h1><?php echo __('Account Registration'); ?></h1>
        <p><?php echo __(
        'Use the forms below to create or update the information we have on file for your account'
        ); ?>
        </p>
    </div>

    <div class="register-card">
        <form action="account.php" method="post">
  <?php csrf_token(); ?>
  <input type="hidden" name="do" value="<?php echo $info['backend'] ? 'import' : 'create'; ?>" />
  
  <div class="form-section">
    <div style="margin-bottom: 1.5rem;">
    <?php
        $cf = $user_form ?: UserForm::getInstance();
        $cf->render(array('staff' => false, 'mode' => 'create'));
    ?>
    </div>
  </div>

  <div class="form-section">
    <hr>
    <h3><?php echo __('Preferences'); ?></h3>
    <div class="input-group timezone-group">
        <label><?php echo __('Time Zone');?>:</label>
        <?php
        $TZ_NAME = 'timezone';
        $TZ_TIMEZONE = $info['timezone'];
        include INCLUDE_DIR.'staff/templates/timezone.tmpl.php'; ?>
        <div class="error"><?php echo $errors['timezone']; ?></div>
    </div>
  </div>

  <div class="form-section">
    <hr>
    <h3><?php echo __('Access Credentials'); ?></h3>
<?php if ($info['backend']) { ?>
    <div class="input-group">
        <label><?php echo __('Login With'); ?>:</label>
        <input type="hidden" name="backend" value="<?php echo $info['backend']; ?>"/>
        <input type="hidden" name="username" value="<?php echo $info['username']; ?>"/>
        <div style="padding: 12px 15px; background: #f7fafc; border-radius: 6px;">
        <?php foreach (UserAuthenticationBackend::allRegistered() as $bk) {
            if ($bk->getBkId() == $info['backend']) {
                echo $bk->getName();
                break;
            }
        } ?>
        </div>
    </div>
<?php } else { ?>
    <div class="input-group">
        <?php echo __('Confirm your email address to set your password.'); ?>
    </div>
<?php } ?>
  </div>

  <div class="button-group">
    <button type="submit" class="btn-primary"><?php echo __('Register'); ?></button>
    <button type="button" class="btn-secondary" onclick="window.location.href='index.php';"><?php echo __('Cancel'); ?></button>
  </div>
        </form>
    </div>
</div>
<?php if (!isset($info['timezone'])) { ?>
<!-- Auto detect client's timezone where possible -->
<script type="text/javascript" src="<?php echo ROOT_PATH; ?>js/jstz.min.js?53339df"></script>
<script type="text/javascript">
$(function() {
    var zone = jstz.determine();
    $('#timezone-dropdown').val(zone.name()).trigger('change');
});
</script>
<?php }
