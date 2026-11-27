<?php
$activePage = $activePage ?? null;
$currentNavigation = $currentNavigation ?? 'view';

// tab key => label; view pages are named "{key}s.php", add pages "{key}.php"
$adminTabs = [
	'song' => 'Song',
	'artist' => 'Artist',
	'user' => 'User',
	'playlist' => 'Playlist',
	'album' => 'Album',
	'label' => 'Label',
];
?>

<div class="tab">
	<ul class="nav nav-tabs justify-content-center">
		<?php foreach ($adminTabs as $tabKey => $tabLabel): ?>
			<li class="nav-item"><a class="nav-link <?= $activePage === $tabKey ? 'active' : '' ?>"
									href="<?= $GLOBALS['PROJECT_ROOT'] ?>/admin/<?= $currentNavigation ?>/<?= $currentNavigation === 'view' ? "{$tabKey}s.php" : "$tabKey.php" ?>"><?= $tabLabel ?></a>
			</li>
		<?php endforeach; ?>
	</ul>
</div>
