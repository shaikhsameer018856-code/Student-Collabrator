<?php
require_once __DIR__ . '/includes/bootstrap.php';
$pageTitle = app_setting($pdo,'site_name','Student Collaborator')??'Student Collaborator';
$siteLogo=site_logo_url($pdo);
$siteContact=app_setting($pdo,'site_contact_email','')??'';
require __DIR__ . '/includes/layout-header.php';
$success = flash('success');
?>
<header class="landing-nav">
  <a class="brand" href="index.php"><span class="brand-mark"><?php if($siteLogo): ?><img src="<?=e($siteLogo)?>" alt=""><?php else: ?><i class="fa-solid fa-diagram-project"></i><?php endif; ?></span><span class="brand-name"><?=e($pageTitle)?></span></a>
  <nav>
    <a href="#features">Features</a><a href="#how">How it works</a><a href="#community">Community</a><a href="#faq">FAQ</a>
  </nav>
  <div class="nav-actions">
    <?php if (is_logged_in()): ?><a class="btn btn-soft" href="<?=e(user_home_path())?>">Dashboard</a>
    <?php else: ?><a class="btn btn-ghost" href="login.php">Sign in</a><a class="btn btn-primary" href="register.php">Get started</a><?php endif; ?>
  </div>
</header>
<main>
  <section class="hero">
    <div class="orb orb-one"></div><div class="orb orb-two"></div>
    <div class="hero-copy">
      <div class="eyebrow"><span></span> Built for ambitious students</div>
      <h1>Turn great ideas into <em>great teams.</em></h1>
      <p>Find collaborators, organize projects, and build the work that shapes your future—all in one focused workspace.</p>
      <div class="hero-actions"><a class="btn btn-primary btn-lg" href="<?=e(is_logged_in()?user_home_path():'register.php')?>">Start collaborating <i class="fa-solid fa-arrow-right"></i></a><a class="btn btn-soft btn-lg" href="explore.php">Explore projects</a></div>
      <div class="trust-row"><span class="avatar-stack"><b>AS</b><b>MK</b><b>LN</b></span><span><strong>Student-led</strong><small>Academic communities</small></span></div>
    </div>
    <div class="hero-product">
      <div class="window-card">
        <div class="window-bar"><span></span><span></span><span></span><div>studentcollab.app</div></div>
        <div class="window-body">
          <div class="mini-side"><b><i class="fa-solid fa-diagram-project"></i></b><i class="fa-solid fa-grid-2"></i><i class="fa-solid fa-folder"></i><i class="fa-solid fa-users"></i><i class="fa-solid fa-bell"></i></div>
          <div class="mini-content">
            <div class="mini-head"><div><small>Illustrative workspace preview</small><h3>Project workspace</h3></div><div class="mini-avatars"><b><i class="fa-solid fa-users"></i></b></div></div>
            <div class="mini-board">
              <div><span>TO DO</span><article><i></i><strong>Literature review</strong><small><b>JD</b> Due soon</small></article><article><i class="purple"></i><strong>Data collection</strong><small><b>ML</b> Upcoming</small></article></div>
              <div><span>IN PROGRESS</span><article><i class="orange"></i><strong>Model training</strong><small><b>RK</b> In progress</small></article></div>
              <div><span>COMPLETED</span><article class="done"><i class="green"></i><strong>Project proposal</strong><small><b>✓</b> Done</small></article></div>
            </div>
          </div>
        </div>
      </div>
    </div>
  </section>
  <section class="logo-strip" aria-label="Platform capabilities"><span>ONE STUDENT WORKSPACE</span><b>Verified student access</b><b>Project collaboration</b><b>Team task boards</b><b>Shared resources</b></section>
  <section class="section" id="features">
    <div class="section-heading"><div><span class="kicker">A complete workspace</span><h2>Everything your team needs</h2></div><p>From finding the right people to shipping the final result, stay aligned in one purpose-built platform.</p></div>
    <div class="feature-grid">
      <article><span class="feature-icon"><i class="fa-solid fa-users"></i></span><h3>Find collaborators</h3><p>Discover students by skills, interests, university, and program.</p></article>
      <article><span class="feature-icon violet"><i class="fa-solid fa-folder-open"></i></span><h3>Manage projects</h3><p>Create, organize, and track every stage of your academic work.</p></article>
      <article><span class="feature-icon orange"><i class="fa-solid fa-list-check"></i></span><h3>Move work forward</h3><p>Assign tasks, set priorities, and use a visual Kanban board.</p></article>
      <article><span class="feature-icon green"><i class="fa-solid fa-comments"></i></span><h3>Stay connected</h3><p>Discuss ideas, share resources, and keep conversations in context.</p></article>
    </div>
  </section>
  <section class="section how" id="how">
    <div class="section-heading centered"><span class="kicker">Simple by design</span><h2>From idea to impact</h2></div>
    <div class="steps"><article><b>01</b><div><i class="fa-solid fa-user-plus"></i></div><h3>Create your profile</h3><p>Share your skills, degree, interests, and academic goals.</p></article><article><b>02</b><div><i class="fa-solid fa-magnifying-glass"></i></div><h3>Discover opportunities</h3><p>Search projects and students that match your ambitions.</p></article><article><b>03</b><div><i class="fa-solid fa-rocket"></i></div><h3>Build together</h3><p>Organize tasks, communicate, and deliver your best work.</p></article></div>
  </section>
  <section class="section community" id="community"><div class="community-card"><div><span class="kicker">Built for student momentum</span><h2>One community.<br>Endless possibilities.</h2><p>Join students turning classroom ideas into projects, research, startups, and experiences.</p><a class="btn btn-light" href="<?= is_logged_in() ? 'explore.php' : 'register.php' ?>">Join the community <i class="fa-solid fa-arrow-right"></i></a></div><div class="stat-grid"><article><strong>Verified</strong><span>Student access</span></article><article><strong>Shared</strong><span>Project workspace</span></article><article><strong>Organized</strong><span>Team tasks</span></article><article><strong>Connected</strong><span>Student community</span></article></div></div></section>
  <section class="section faq" id="faq"><div class="section-heading centered"><span class="kicker">FAQ</span><h2>Questions, answered</h2></div><div class="faq-list"><details open><summary>Who can use Student Collaborator?</summary><p>University students from any department can create projects and find collaborators.</p></details><details><summary>Can I create an academic or FYP team?</summary><p>Yes. Projects support academic, research, hackathon, open-source, and personal categories.</p></details><details><summary>Is the platform free?</summary><p>Yes. The local XAMPP edition is free to use and can be configured for your institution.</p></details></div></section>
</main>
<footer class="footer"><a class="brand" href="index.php"><span class="brand-mark"><?php if($siteLogo): ?><img src="<?=e($siteLogo)?>" alt=""><?php else: ?><i class="fa-solid fa-diagram-project"></i><?php endif; ?></span><span class="brand-name"><?=e($pageTitle)?></span></a><p>Build better, together.</p><?php if($siteContact): ?><a href="mailto:<?=e($siteContact)?>"><?=e($siteContact)?></a><?php endif; ?><span>© <?= date('Y') ?> <?=e($pageTitle)?></span></footer>
<?php require __DIR__ . '/includes/layout-footer.php'; ?>
