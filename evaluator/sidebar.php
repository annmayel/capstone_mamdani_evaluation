<?php
// Sidebar variables are provided by the authenticated evaluator page.
$sidebarName = $sidebarName ?: 'Evaluator';
$sidebarEmail = $sidebarEmail ?: 'No email available';
?>
<aside class="sidebar evaluator-sidebar" id="evaluator-sidebar" aria-label="Evaluator navigation">
  <div class="sidebar-header">
    <img class="logo-icon" src="../images_bgnd/CSUCC%20LOGO.png" alt="" aria-hidden="true">
    <div class="brand-copy"><span class="brand-line">CAPSTONE</span><span class="brand-line brand-emphasis">EVALUATION SYSTEM</span><small>EVALUATOR PORTAL</small></div>
  </div>
  <ul class="sidebar-nav">
    <li class="nav-section-label">WORKSPACE</li>
    <li><a href="dashboard.php" <?=$sidebarActive === 'dashboard' ? 'class="active" aria-current="page"' : ''?>><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M4 13.5h7V20H4zM13 4h7v7h-7zM13 13.5h7V20h-7zM4 4h7v7H4z"/></svg></span><span class="nav-label">Dashboard</span></a></li>
    <?php if (($_SESSION['user']['role'] ?? '') === 'dean'): ?><li><a href="../dean/dashboard.php"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 17l5-5-5-5M15 12H3"/><path d="M12 3h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6"/></svg></span><span class="nav-label">Chairperson Portal</span></a></li><?php endif; ?>
    <li class="nav-section-label">EVALUATION</li>
    <li><a href="projects.php" <?=$sidebarActive === 'projects' ? 'class="active" aria-current="page"' : ''?>><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3.5 8.5A2.5 2.5 0 0 1 6 6h4l2 2h6.5A2.5 2.5 0 0 1 21 10.5v7A2.5 2.5 0 0 1 18.5 20h-13A2.5 2.5 0 0 1 3 17.5v-9zM3.5 9.5h17"/></svg></span><span class="nav-label">Evaluation Workspace</span></a></li>
    <li><a href="evaluation_history.php" <?=$sidebarActive === 'history' ? 'class="active" aria-current="page"' : ''?>><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 7v5l3 2M16 2.5v3M8 2.5v3M4 9.5h3M17 9.5h3M12 2.5a9.5 9.5 0 1 0 0 19 9.5 9.5 0 0 0 0-19z"/></svg></span><span class="nav-label">Evaluation History</span></a></li>
    <li class="nav-section-label">ACCOUNT</li>
    <li><a href="profile.php" <?=$sidebarActive === 'profile' ? 'class="active" aria-current="page"' : ''?>><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 8a3.5 3.5 0 1 0 0 7 3.5 3.5 0 0 0 0-7zm-6.5 9.5c1.7-2.5 4.3-3.8 6.5-3.8s4.8 1.3 6.5 3.8"/></svg></span><span class="nav-label">Profile</span></a></li>
    <li><a href="../logout.php"><span class="nav-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M9 7V5a2 2 0 0 1 2-2h6a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-6a2 2 0 0 1-2-2v-2M14 12H4M6 9l-3 3 3 3"/></svg></span><span class="nav-label">Logout</span></a></li>
  </ul>
  <div class="sidebar-user evaluator-sidebar-user"><div class="sidebar-user-avatar" aria-hidden="true"><?=esc(strtoupper(substr($sidebarName, 0, 1)))?></div><div class="sidebar-user-info"><h5><?=esc($sidebarName)?></h5><p><?=esc($sidebarEmail)?></p></div></div>
</aside>
