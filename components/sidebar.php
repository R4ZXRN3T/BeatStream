<?php
// Reusable sidebar component
// Usage: set $activePage = 'home'|'search'|'discover'|'create'|'admin'|'likes' before include.

$activePage = $activePage ?? '';

$root = $GLOBALS['PROJECT_ROOT'] ?? '';

$links = [
	'home' => ['label' => 'Home', 'href' => $root . '/', 'class' => 'bi-house-door'],
	'discover' => ['label' => 'Discover', 'href' => $root . '/discover/', 'class' => 'bi-compass'],
	'create' => ['label' => 'Create', 'href' => $root . '/create/', 'class' => 'bi-plus-square'],
];

?>
<nav class="col-md-2 d-none d-md-block sidebar py-4 fixed-top">
	<div class="nav flex-column py-4">
		<?php foreach ($links as $key => $link):
			if ($activePage === $key) {
				$link['class'] .= '-fill';
			}
			?>
			<a href="<?= htmlspecialchars($link['href']) ?>"
			   class="nav-link mb-2 <?= $activePage === $key ? 'active' : '' ?>">
				<i class="bi <?= $link['class'] ?> me-2"></i><?= htmlspecialchars($link['label']) ?>
			</a>
		<?php endforeach; ?>

		<!-- Shown by the script below for admins -->
		<a href="<?= htmlspecialchars($root . '/admin/') ?>" id="sidebarAdminLink"
		   class="nav-link mb-2 d-none <?= $activePage === 'admin' ? 'active' : '' ?>">
			<i class="bi bi-tools me-2"></i>Admin
		</a>

		<?php
		if ($activePage === 'likes') {
			$likesClass = 'bi-heart-fill';
		} else {
			$likesClass = 'bi-heart';
		}
		?>
		<!-- Shown by the script below for users with access. LM = the user's Liked Music, see PlaylistController -->
		<div id="sidebarLibrary" class="d-none">
			<hr class="sidebar-separator">
			<a href="<?= htmlspecialchars($root . '/view/playlist.php?id=LM') ?>"
			   class="nav-link mb-2 <?= $activePage === 'likes' ? 'active' : '' ?>">
				<i class="bi <?= $likesClass ?> me-2"></i>Liked Music
			</a>
		</div>
	</div>
</nav>
<script>
	Api.me().then(user => {
		if (user?.isAdmin) document.getElementById('sidebarAdminLink').classList.remove('d-none');
		if (user?.hasAccess) document.getElementById('sidebarLibrary').classList.remove('d-none');
	}).catch(error => console.error(error));
</script>
