<?php
$hostEventUrl = getBaseUrl() . 'organizer/apply.php';
if (function_exists('hasRole') && hasRole('organizer')) {
    $hostEventUrl = getBaseUrl() . 'organizer/dashboard.php';
} elseif (function_exists('hasRole') && hasRole('admin')) {
    $hostEventUrl = getBaseUrl() . 'admin/dashboard.php';
}
?>
<footer class="site-footer">
  <div class="wrap footer-grid">
    <div class="footer-brand-block"><a class="wordmark wordmark--footer" href="<?php echo getBaseUrl(); ?>"><span class="wordmark__symbol" aria-hidden="true">e</span>eventms</a><p>Good things happen when people get together.</p></div>
    <div><h2 class="footer-heading">Explore</h2><a href="<?php echo getBaseUrl(); ?>browse_events.php">Find events</a><a href="<?php echo getBaseUrl(); ?>#popular-categories">Browse categories</a></div>
    <div><h2 class="footer-heading">Organizers</h2><a href="<?php echo htmlspecialchars($hostEventUrl); ?>">Host an event</a><a class="footer-cta" href="<?php echo getBaseUrl(); ?>register.php">Create account</a></div>
    <div><h2 class="footer-heading">A good thing in your inbox</h2><p class="footer-newsletter-copy">Local events around Tarkwa and Takoradi, every now and then.</p><div class="newsletter-form" role="group" aria-label="Newsletter sign-up"><label class="visually-hidden" for="footer-newsletter-email">Email address</label><input id="footer-newsletter-email" type="email" autocomplete="email" placeholder="you@example.com" required><button type="button" data-newsletter-button>Join list</button></div><p class="newsletter-message" id="footer-newsletter-message" aria-live="polite">No noise, just good plans.</p><a href="mailto:hello@eventms.com">hello@eventms.com</a></div>
  </div>
  <div class="wrap footer-bottom"><span>© <?php echo date('Y'); ?> EventMS</span><span>Made for getting together.</span></div>
</footer>
<script src="<?php echo getAssetUrl('js/script.js'); ?>" defer></script>
<?php if (isset($additionalScripts)): ?><?php echo $additionalScripts; ?><?php endif; ?>
