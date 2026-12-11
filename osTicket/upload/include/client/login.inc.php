<meta name="viewport" content="width=device-width, initial-scale=1">
<?php
if(!defined('OSTCLIENTINC')) die('Access Denied');

$email=Format::input($_POST['luser']?:$_GET['e']);
$passwd=Format::input($_POST['lpasswd']?:$_GET['t']);

$content = Page::lookupByType('banner-client');
$imageOptions = $content ? $content->getInlineImageOptions() : [];

if ($content) {
    list($title, $body) = $ost->replaceTemplateVariables(
        array($content->getLocalName(), $content->getLocalBody()));
} else {
    $title = __('Sign In');
    $body = __('To better serve you, we encourage our clients to register for an account.');
}
?>

<div id="login-page-wrapper">
    <div class="form-header-main">
        <h1><?php echo Format::display($title, true, true, $imageOptions); ?></h1>
        <p><?php echo Format::display($body, true, true, $imageOptions); ?></p>
    </div>

    <div class="auth-card">
        <form action="login.php" method="post" id="clientLogin">
            <?php csrf_token(); ?>
            
            <?php if ($errors['err']) { ?>
                <div class="error-banner"><?php echo Format::htmlchars($errors['err']); ?></div>
            <?php } elseif ($errors['login']) { ?>
                <div class="error-banner"><?php echo Format::htmlchars($errors['login']); ?></div>
            <?php } ?>

            <div class="input-group">
                <label for="username"><?php echo __('Email or Username'); ?></label>
                <input id="username" placeholder="name@example.com" type="text" name="luser" value="<?php echo $email; ?>" class="nowarn">
            </div>

            <div class="input-group">
                <label for="passwd"><?php echo __('Password'); ?></label>
                <input id="passwd" placeholder="<?php echo __('Enter password'); ?>" type="password" name="lpasswd" maxlength="128" value="<?php echo $passwd; ?>" class="nowarn">
            </div>

            <?php Signal::send('login.challenge.render', 'client'); ?>
            <button type="submit" class="btn-primary"><?php echo __('Sign In'); ?></button>
        </form>

        <?php
        // External sign-in (OAuth2/OpenID Connect, e.g. Keycloak) backends that
        // are enabled for end users by their plugin instance.
        $ext_bks = array();
        foreach (UserAuthenticationBackend::allRegistered() as $bk)
            if ($bk instanceof ExternalAuthentication)
                $ext_bks[] = $bk;

        if (count($ext_bks)) { ?>
            <div class="auth-divider"><span><?php echo __('or'); ?></span></div>
            <?php foreach ($ext_bks as $bk) { ?>
                <div class="external-auth"><?php $bk->renderExternalLink(); ?></div>
            <?php }
        } ?>
    </div>

    <div class="auth-footer-links">
        <?php if ($suggest_pwreset) { ?>
            <a class="link-muted" href="pwreset.php"><?php echo __('Forgot Password?'); ?></a>
        <?php } ?>
        <?php if ($cfg && $cfg->isClientRegistrationEnabled()) { ?>
            <a href="account.php?do=create"><?php echo __("Don't have an account? Sign up"); ?></a>
        <?php } ?>
        <a href="<?php echo ROOT_PATH; ?>scp/"><?php echo __('Are you an Agent?'); ?></a>
    </div>
</div>