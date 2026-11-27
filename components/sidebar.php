<?php
// Reusable sidebar component
// Usage: set $activePage = 'home'|'search'|'discover'|'create'|'admin' before include.
// Optional: set $sidebarBgClass = 'bg-light' (default) or ''.

$activePage = $activePage ?? '';
$sidebarBgClass = $sidebarBgClass ?? 'bg-light';

$root = $GLOBALS['PROJECT_ROOT'] ?? '';

$links = [
	'home' => ['label' => 'Home', 'href' => $root . '/'],
	'discover' => ['label' => 'Discover', 'href' => $root . '/discover/'],
	'create' => ['label' => 'Create', 'href' => $root . '/create/'],
];

?>
<nav class="col-md-2 d-none d-md-block <?= htmlspecialchars($sidebarBgClass) ?> sidebar py-4 fixed-top">
	<div class="nav flex-column py-4">
		<?php foreach ($links as $key => $link): ?>
			<a href="<?= htmlspecialchars($link['href']) ?>"
			   class="nav-link mb-2 <?= $activePage === $key ? 'active' : '' ?>">
				<?= htmlspecialchars($link['label']) ?>
			</a>
		<?php endforeach; ?>

		<!-- Shown by the script below for admins -->
		<a href="<?= htmlspecialchars($root . '/admin/') ?>" id="sidebarAdminLink"
		   class="nav-link mb-2 d-none <?= $activePage === 'admin' ? 'active' : '' ?>">
			Admin
		</a>
	</div>
</nav>
<script>
	Api.me().then(user => {
		if (user?.isAdmin) document.getElementById('sidebarAdminLink').classList.remove('d-none');
	}).catch(error => console.error(error));
</script>
