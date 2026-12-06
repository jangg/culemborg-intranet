<?php
/* ------------------------------------------------------------------
 * Kersteffect op de homepage (alleen beheerder, dec 2026)
 * De beheerder kiest een ingangsdatum en een einddatum. Op die dagen
 * (beide dagen meegerekend) krijgt home.php een winterse achtergrond en
 * vallende sneeuw (css/kerst.css). Daarbuiten ziet de homepage er gewoon uit.
 * De datums staan in de tabel instelling (sleutels kerst_van en kerst_tot),
 * zie class Instelling in class/c_documenten.php.
 * ------------------------------------------------------------------ */
require_once('config.php');
include_once('class/c_user.php');
include_once('class/c_documenten.php');

require_recht('beheerder');
$curr_user = new User('id', $_SESSION['userid']);

/* Is $d een echte datum in de vorm JJJJ-MM-DD? (zo stuurt <input type="date"> hem op)
   createFromFormat maakt van 2026-02-31 stilletjes 3 maart; door terug te
   vergelijken met de invoer vangen we dat af. */
function geldigeDatum (string $d): bool
{
	$dt = DateTime::createFromFormat('!Y-m-d', $d);
	return $dt !== false && $dt->format('Y-m-d') === $d;
}

$fouten = [];
$van = Instelling::get('kerst_van');
$tot = Instelling::get('kerst_tot');

if (isset($_POST['uitzetten'])) {
	Instelling::set('kerst_van', '');
	Instelling::set('kerst_tot', '');
	header('Location: kersteffect.php?uit=1');
	exit();
}
if (isset($_POST['opslaan'])) {
	$van = trim((string)($_POST['van'] ?? ''));
	$tot = trim((string)($_POST['tot'] ?? ''));
	if (!geldigeDatum($van)) $fouten[] = 'Vul een geldige ingangsdatum in.';
	if (!geldigeDatum($tot)) $fouten[] = 'Vul een geldige einddatum in.';
	if (!$fouten && $tot < $van) $fouten[] = 'De einddatum ligt vóór de ingangsdatum.';
	if (!$fouten) {
		Instelling::set('kerst_van', $van);
		Instelling::set('kerst_tot', $tot);
		header('Location: kersteffect.php?opgeslagen=1');
		exit();
	}
}

/* Wat de homepage nu doet, in gewone woorden */
$vandaag = date('Y-m-d');
$opgeslagenVan = Instelling::get('kerst_van');
$opgeslagenTot = Instelling::get('kerst_tot');
if ($opgeslagenVan === '' || $opgeslagenTot === '') {
	$status = ['secondary', 'Het kersteffect staat uit: er zijn geen datums ingesteld.'];
} elseif (Instelling::kerstActief()) {
	$status = ['success', 'Het kersteffect is nu te zien, tot en met ' . Tools::nlDatumLang(new DateTimeImmutable($opgeslagenTot)) . '.'];
} elseif ($vandaag < $opgeslagenVan) {
	$status = ['info', 'Het kersteffect begint op ' . Tools::nlDatumLang(new DateTimeImmutable($opgeslagenVan)) . '.'];
} else {
	$status = ['secondary', 'Het kersteffect is afgelopen op ' . Tools::nlDatumLang(new DateTimeImmutable($opgeslagenTot)) . '. Stel nieuwe datums in voor volgend jaar.'];
}
?>
<!DOCTYPE html>
<html lang="nl-NL">
<head>
	<?php include('includes/head.php'); ?>
	<style>.bluefont { color: #304280; font-weight: 300; }</style>
</head>
<body class="bodystyle">
<?php include('includes/navbar.php'); ?>
<main role="main">
<div class="container mb-5" style="max-width: 760px;">
	<h1 class="display-4 bluefont p-3 mt-md-5">Kersteffect</h1>
	<p>Tussen deze datums krijgt de homepage een winterse achtergrond met vallende sneeuw.
		Beide dagen tellen mee. Daarna gaat het effect vanzelf weer uit.</p>

	<?php if (isset($_GET['opgeslagen'])): ?><div class="alert alert-success">De datums zijn opgeslagen.</div><?php endif; ?>
	<?php if (isset($_GET['uit'])): ?><div class="alert alert-success">Het kersteffect is uitgezet.</div><?php endif; ?>
	<?php foreach ($fouten as $f): ?><div class="alert alert-warning"><?= h($f) ?></div><?php endforeach; ?>
	<div class="alert alert-<?= h($status[0]) ?>"><?= h($status[1]) ?></div>

	<form method="POST" action="kersteffect.php">
		<?= csrf_veld() ?>
		<div class="form-row">
			<div class="form-group col-sm-6">
				<label for="van"><strong>Ingangsdatum</strong></label>
				<input type="date" class="form-control" id="van" name="van" value="<?= h($van) ?>" required>
			</div>
			<div class="form-group col-sm-6">
				<label for="tot"><strong>Einddatum</strong></label>
				<input type="date" class="form-control" id="tot" name="tot" value="<?= h($tot) ?>" required>
			</div>
		</div>
		<button name="opslaan" value="1" class="btn btn-primary">Opslaan</button>
	</form>

	<?php if ($opgeslagenVan !== ''): ?>
	<form method="POST" action="kersteffect.php" class="mt-3" onsubmit="return confirm('Het kersteffect uitzetten en de datums wissen?');">
		<?= csrf_veld() ?>
		<button name="uitzetten" value="1" class="btn btn-outline-secondary">Nu uitzetten</button>
	</form>
	<?php endif; ?>
</div>
</main>
</body>
</html>
