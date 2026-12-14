<?php
if (session_status() === PHP_SESSION_NONE) { session_start(); }
require_once __DIR__ . '/../config/database.php';
$isLoggedIn = isset($_SESSION['user_id']);
$userRole = isset($_SESSION['user_role']) ? (string)$_SESSION['user_role'] : '';
$userName = isset($_SESSION['user_name']) ? (string)$_SESSION['user_name'] : '';
$currentPage = basename($_SERVER['PHP_SELF'] ?? '', '.php');
?>
<a class="skip-link" href="#main-content">Skip to content</a>
<header class="site-header<?php echo $currentPage === 'index' ? ' site-header--home' : ''; ?>">
  <div class="site-header__inner">
    <a class="wordmark" href="<?php echo getBaseUrl(); ?>" aria-label="EventMS home">
      <span class="wordmark__symbol" aria-hidden="true"><svg viewBox="0 0 24 24" focusable="false"><path d="M5 12.5a7 7 0 1 0 2-5m-2 0v5h5"/></svg></span>
      <span>EventMS</span>
    </a>
    <?php if ($isLoggedIn): ?><button class="workspace-toggle" type="button" aria-controls="sidebarMenu" aria-expanded="false" aria-label="Open workspace navigation" hidden>Menu</button><?php endif; ?>
    <button class="menu-toggle" type="button" aria-controls="primary-navigation" aria-expanded="false" aria-label="Open navigation"><span></span><span></span></button>
    <nav class="primary-nav" id="primary-navigation" aria-label="Main navigation">
      <a <?php echo $currentPage === 'index' ? 'aria-current="page"' : ''; ?> href="<?php echo getBaseUrl(); ?>">Home</a>
      <a <?php echo in_array($currentPage, ['browse_events', 'event_details'], true) ? 'aria-current="page"' : ''; ?> href="<?php echo getBaseUrl(); ?>browse_events.php">Explore</a>
      <a href="<?php echo getBaseUrl(); ?>browse_events.php#event-category">Categories</a>
      <div class="nav-account">
      <?php if ($isLoggedIn):
        $dashboard = $userRole === 'admin' ? 'admin/dashboard.php' : ($userRole === 'organizer' ? 'organizer/dashboard.php' : 'attendee/dashboard.php');
        $profile = $userRole === 'admin' ? 'admin/profile.php' : ($userRole === 'organizer' ? 'organizer/profile.php' : 'attendee/profile.php');
        $avatarInitial = strtoupper(substr(trim($userName), 0, 1));
        if ($avatarInitial === '') $avatarInitial = 'U'; ?>
        <?php if ($userRole === 'organizer'): ?><a class="button button--small" href="<?php echo getBaseUrl(); ?>organizer/create_event.php">Create event</a>
        <?php elseif ($userRole === 'attendee'): ?><a href="<?php echo getBaseUrl(); ?>organizer/apply.php">Host an event</a><?php endif; ?>
        <button class="nav-user" type="button" aria-expanded="false" aria-controls="account-menu" aria-label="Account options for <?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?>">
          <span class="nav-user__avatar" aria-hidden="true"><?php echo htmlspecialchars($avatarInitial, ENT_QUOTES, 'UTF-8'); ?></span>
          <span class="nav-user__details"><span class="nav-user__name"><?php echo htmlspecialchars($userName, ENT_QUOTES, 'UTF-8'); ?></span><span class="nav-user__role"><?php echo htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8'); ?></span></span>
        </button>
        <div class="account-menu" id="account-menu" hidden>
          <?php if ($userRole === 'attendee'): ?><a href="<?php echo getBaseUrl(); ?>attendee/my_bookings.php">My tickets</a><?php endif; ?>
          <a href="<?php echo getBaseUrl() . $dashboard; ?>">Dashboard</a>
          <a href="<?php echo getBaseUrl() . $profile; ?>">Profile</a>
          <a href="<?php echo getBaseUrl(); ?>logout.php">Log out</a>
        </div>
        <noscript>
          <?php if ($userRole === 'attendee'): ?><a href="<?php echo getBaseUrl(); ?>attendee/my_bookings.php">My tickets</a><?php endif; ?>
          <a href="<?php echo getBaseUrl() . $dashboard; ?>">Dashboard</a>
          <a href="<?php echo getBaseUrl() . $profile; ?>">Profile</a>
          <a href="<?php echo getBaseUrl(); ?>logout.php">Log out</a>
        </noscript>
      <?php else: ?>
        <a class="nav-login" href="<?php echo getBaseUrl(); ?>login.php">Log in</a>
        <a href="<?php echo getBaseUrl(); ?>organizer/apply.php">Host an event</a>
        <a class="button button--small" href="<?php echo getBaseUrl(); ?>register.php">Create account</a>
      <?php endif; ?>
      </div>
    </nav>
  </div>
</header>
<?php if ($isLoggedIn): ?>
  <div class="workspace-context">
    <div class="workspace-context__inner">
      <nav aria-label="Breadcrumb">
        <a href="<?php echo getBaseUrl() . $dashboard; ?>">Workspace</a>
        <span aria-hidden="true">/</span>
        <span aria-current="page"><?php echo htmlspecialchars(ucwords(str_replace('_', ' ', $currentPage)), ENT_QUOTES, 'UTF-8'); ?></span>
      </nav>
      <span class="workspace-context__role"><?php echo htmlspecialchars(ucfirst($userRole), ENT_QUOTES, 'UTF-8'); ?> workspace</span>
      <?php if ($userRole === 'organizer'): ?>
        <a class="button button--small" href="<?php echo getBaseUrl(); ?>organizer/create_event.php"><span aria-hidden="true">+</span> Create event</a>
      <?php elseif ($userRole === 'attendee'): ?>
        <a class="button button--small button--outline" href="<?php echo getBaseUrl(); ?>browse_events.php">Find events</a>
      <?php endif; ?>
    </div>
  </div>
<?php endif; ?>
<?php if (function_exists('displayFlashMessages')): ?><div class="flash-region wrap"><?php displayFlashMessages(); ?></div><?php endif; ?>
