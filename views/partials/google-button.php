<?php

/*
 * "Continue with Google" button (login, sign-up and profile pages).
 * Variables: $google (from GoogleAuthService::buttonData()), $divider ('after' or 'none')
 * Google draws the official button into [data-google-button]; assets/js/google-auth.js
 * sends the ID token to $google['endpoint'], which verifies it on the server.
 */

?>
<div class="google-auth" data-google-auth data-testid="google-auth"
     data-client-id="<?= e($google['clientId']) ?>"
     data-nonce="<?= e($google['nonce']) ?>"
     data-endpoint="<?= e($google['endpoint']) ?>"
     data-text="<?= e($google['text']) ?>"
     data-next="<?= e($google['next']) ?>">
    <div class="google-auth-button" data-google-button></div>
    <noscript><p class="small text-muted text-center mb-0">Continue with Google needs JavaScript.</p></noscript>
    <p class="small text-muted text-center mt-2 mb-0 d-none" role="status" data-google-status>
        <span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>Signing you in with Google…
    </p>
    <div class="alert alert-danger small mt-2 mb-0 d-none" role="alert" data-google-error data-testid="google-error"></div>
</div>
<?php if (($divider ?? 'after') === 'after') : ?>
    <div class="auth-divider" role="separator" aria-label="or"><span>or</span></div>
<?php endif; ?>
