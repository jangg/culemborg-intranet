<?php
include_once('config.php');
include_once('class/c_user.php');
include_once('class/c_bijeenkomst.php');
include_once('class/c_uitnodiging.php');

/* ------------------------------------------------------------------
 * Aanmeldlijst van één bijeenkomst (dec 2026)
 *
 * Iedereen die is ingelogd ziet de gegevens en wie er komen.
 * Een genodigde meldt zich hier aan of af, met een opmerking.
 * Met het recht 'presentie_anderen' kun je ook anderen aan- of afmelden.
 * De link naar Beheer (bijeenkomst_beheer.php) ziet alleen de beheerder.
 * Alles wat opslaat gaat via POST, daarna een redirect (zie ONDERHOUD.md,
 * "Melding na opslaan").
 * ------------------------------------------------------------------ */
require_login();
$curr_user = new User('id', $_SESSION['userid']);
$mijnId    = (int)$_SESSION['userid'];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$b  = Bijeenkomst::lees($id);
if (!$b)
{
	$_SESSION['bijeenkomst_melding'] = ['warning', 'Deze bijeenkomst bestaat niet (meer).'];
	header('location: bijeenkomsten.php');
	exit();
}
$magBeheren   = heeft_recht('beheerder');			// link naar Beheer
$magAnderen   = heeft_recht('presentie_anderen');	// anderen aan-/afmelden (de beheerder mag dit ook)

if (!$b->isVoorbij() && isset($_POST['antwoord']))
{
	$antwoord = $_POST['antwoord'] === 'j' ? 'j' : 'n';
	$wie = (int)($_POST['user_id'] ?? $mijnId);
	if ($wie !== $mijnId)
		require_recht('presentie_anderen');	// een ander aan-/afmelden mag alleen met dit recht
	$u = Uitnodiging::vanGebruiker($b->id, $wie);
	if (!$u)
		$_SESSION['bijeenkomst_melding'] = ['warning', 'Deze persoon is niet uitgenodigd voor deze bijeenkomst.'];
	else
	{
		// Je eigen opmerking pas je aan in het formulier; bij een ander blijft zijn opmerking staan.
		$opmerking = $wie === $mijnId ? (string)($_POST['opmerking'] ?? '') : $u->opmerking;
		if ($u->zetAntwoord($antwoord, $opmerking))
			$_SESSION['bijeenkomst_melding'] = ['success', h($wie === $mijnId ? 'Je antwoord is opgeslagen.' : $u->naam() . ': opgeslagen.')];
		else
			$_SESSION['bijeenkomst_melding'] = ['danger', 'Opslaan is niet gelukt.'];
	}
	header('location: bijeenkomst.php?id=' . $b->id);
	exit();
}

$melding = $_SESSION['bijeenkomst_melding'] ?? NULL;
unset($_SESSION['bijeenkomst_melding']);

$genodigden = Uitnodiging::lijstVoor($b->id);
$mijn = NULL;
$telling = ['j' => 0, 'n' => 0, '' => 0];
foreach ($genodigden as $u)
{
	$telling[$u->antwoord] = ($telling[$u->antwoord] ?? 0) + 1;
	if ($u->user_id === $mijnId)
		$mijn = $u;
}
$open = !$b->isVoorbij();
?>
<!DOCTYPE HTML>
<html lang="nl-NL">
<head>
	<?php include('includes/head.php'); ?>
	<link href="css/jumbotron.css" rel="stylesheet" type="text/css">
</head>
<body class="bodystyle">
<?php include('includes/navbar.php'); ?>
<div class="jumbotron">
	<div class="container my-5">
		<p><a href="bijeenkomsten.php">&larr; Alle bijeenkomsten</a>
			<?php if ($magBeheren): ?>
				<a href="bijeenkomst_beheer.php?id=<?= (int)$b->id ?>" class="ml-3">Beheer (gegevens, genodigden, mail)</a>
			<?php endif; ?>
		</p>
		<h3 class="text-muted"><?= h(ucfirst($b->wanneerTekst())) ?></h3>
		<h1 class="mb-3"><?= h($b->titel) ?></h1>
		<?php if ($b->locatie !== ''): ?>
			<p><i class="fa-solid fa-location-dot"></i> <?= h($b->locatie) ?></p>
		<?php endif; ?>
		<?= Bijeenkomst::alineasHtml($b->tekst) ?>

		<?php if ($melding): ?>
			<div class="alert alert-<?= h($melding[0]) ?>"><?= $melding[1] /* bevat al veilige HTML */ ?></div>
		<?php endif; ?>

		<?php if (!$open): ?>
			<div class="alert alert-secondary">Deze bijeenkomst is voorbij. Aan- en afmelden kan niet meer.</div>
		<?php elseif ($mijn): ?>
			<div class="card mb-4"><div class="card-body">
				<h5 class="card-title">Kom je?</h5>
				<p>Je antwoord nu:
					<?= $mijn->antwoord === 'j' ? '<strong class="text-success">ik kom</strong>'
					  : ($mijn->antwoord === 'n' ? '<strong class="text-danger">ik kom niet</strong>' : '<strong>nog niet gereageerd</strong>') ?>
				</p>
				<form method="POST" action="bijeenkomst.php">
					<?= csrf_veld() ?>
					<input type="hidden" name="id" value="<?= (int)$b->id ?>">
					<div class="form-group">
						<label for="opmerking">Opmerking (niet verplicht), bijvoorbeeld "ik kom wat later"</label>
						<input type="text" class="form-control" id="opmerking" name="opmerking" maxlength="500" value="<?= h($mijn->opmerking) ?>">
					</div>
					<button type="submit" name="antwoord" value="j" class="btn btn-success">Ja, ik kom</button>
					<button type="submit" name="antwoord" value="n" class="btn btn-danger">Nee, ik kom niet</button>
				</form>
			</div></div>
		<?php else: ?>
			<p><em>Je bent voor deze bijeenkomst niet uitgenodigd.</em></p>
		<?php endif; ?>

		<h4 class="mt-4">Genodigden</h4>
		<p>
			<span class="text-success"><?= $telling['j'] ?> komen</span> &middot;
			<span class="text-danger"><?= $telling['n'] ?> komen niet</span> &middot;
			<span class="text-muted"><?= $telling[''] ?> nog niet gereageerd</span>
		</p>
		<table class="table table-sm bg-white">
			<thead>
				<tr><th></th><th>Naam</th><th>Antwoord</th><th>Opmerking</th><?php if ($magAnderen && $open): ?><th>Wijzigen</th><?php endif; ?></tr>
			</thead>
			<tbody>
			<?php $i = 0; foreach ($genodigden as $u): $i++; ?>
				<tr>
					<td><?= $i ?></td>
					<td><?= h($u->naam()) ?></td>
					<td>
						<?php if ($u->antwoord === 'j'): ?><span class="badge badge-success">komt</span>
						<?php elseif ($u->antwoord === 'n'): ?><span class="badge badge-danger">komt niet</span>
						<?php else: ?><span class="badge badge-secondary">nog niet</span><?php endif; ?>
					</td>
					<td><?= h($u->opmerking) ?></td>
					<?php if ($magAnderen && $open): ?>
						<td class="text-nowrap">
							<form method="POST" action="bijeenkomst.php" class="d-inline">
								<?= csrf_veld() ?>
								<input type="hidden" name="id" value="<?= (int)$b->id ?>">
								<input type="hidden" name="user_id" value="<?= (int)$u->user_id ?>">
								<button type="submit" name="antwoord" value="j" class="btn btn-sm btn-outline-success py-0"<?= $u->antwoord === 'j' ? ' disabled' : '' ?>>ja</button>
								<button type="submit" name="antwoord" value="n" class="btn btn-sm btn-outline-danger py-0"<?= $u->antwoord === 'n' ? ' disabled' : '' ?>>nee</button>
							</form>
						</td>
					<?php endif; ?>
				</tr>
			<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<?php include('includes/footer.php'); ?>
</body>
</html>
