<?php
include_once('config.php');
include_once('class/c_bijeenkomst.php');
include_once('class/c_uitnodiging.php');

/* ------------------------------------------------------------------
 * Aan- of afmelden voor een bijeenkomst vanuit de mail (dec 2026)
 *
 * De knoppen in de mail (zie bijeenkomst_beheer.php) wijzen hierheen:
 *   rsvp.php?t=<persoonlijke token>&a=ja   of   &a=nee
 * Inloggen is niet nodig: de token bewijst wie het is en voor welke
 * bijeenkomst (class Uitnodiging).
 *
 * Waarom nog een knop "Bevestigen"?
 *   Virusscanners en Outlook (Safe Links) openen links in een mail vaak
 *   automatisch om ze te controleren. Als het openen van de link (GET) de
 *   keuze al zou opslaan, kan zo'n scanner iemand aan- én weer afmelden.
 *   Scanners klikken geen knoppen in een formulier (POST). Daarom slaat
 *   alleen de knop "Bevestigen" de keuze op. Daar kan ook een opmerking bij.
 *
 * Het formulier heeft gewoon een CSRF-token (csrf_veld); dat werkt ook
 * zonder inloggen, want config.php start voor iedereen een sessie.
 * ------------------------------------------------------------------ */

$token = (string)($_POST['t'] ?? $_GET['t'] ?? '');
$antw  = (string)($_POST['a'] ?? $_GET['a'] ?? '');
$keuze = ['ja' => 'j', 'nee' => 'n'][$antw] ?? NULL;

$u = Uitnodiging::zoekOpToken($token);
$b = $u ? Bijeenkomst::lees($u->bijeenkomst_id) : NULL;
if (!$b)
	$u = NULL;

$opgeslagen = FALSE;
$fout = FALSE;
if ($u && $keuze && isset($_POST['bevestig']))
{
	$opgeslagen = $u->zetAntwoord($keuze, (string)($_POST['opmerking'] ?? ''));
	$fout = !$opgeslagen;
}
$link  = fn($a) => 'rsvp.php?t=' . rawurlencode($token) . '&a=' . $a;
$ander = $keuze === 'j' ? 'nee' : 'ja';
?>
<!DOCTYPE html>
<html lang="nl-NL">
<head>
	<?php include('includes/head.php'); ?>
</head>
<body class="bodystyle">
<div class="container">
	<div class="row mt-5 text-center">
		<div class="col-lg-3"></div>
		<div class="col-lg-6">
			<img src="logos/<?= h(LOC_LOGO) ?>" alt="Logo <?= h(LOC_NAME) ?>" width="223"><br/><br/>
		</div>
		<div class="col-lg-3"></div>
	</div>
	<div class="row">
		<div class="col-lg-3"></div>
		<div class="col-lg-6" style="font-size: 1.15rem;">
		<?php if (!$u): ?>
			<div class="alert alert-warning">
				Deze link werkt niet (meer). Misschien is de bijeenkomst al geweest of afgelast,
				of heb je inmiddels een nieuwere mail gekregen. Gebruik dan de knoppen in die nieuwste mail.
			</div>
			<p>Je kunt je ook aan- of afmelden via het <a href="index.php">intranet</a>, onder <em>Bijeenkomsten</em>.</p>

		<?php else: ?>
			<h3><?= h($b->titel) ?></h3>
			<p><?= h(ucfirst($b->wanneerTekst())) ?><?= $b->locatie !== '' ? '<br/>' . h($b->locatie) : '' ?></p>

			<?php if (!$keuze): ?>
				<div class="alert alert-warning">Deze link is niet compleet. Klik op een van de knoppen in de mail.</div>

			<?php elseif ($opgeslagen): ?>
				<div class="alert <?= $keuze === 'j' ? 'alert-success' : 'alert-secondary' ?>">
					<?= $keuze === 'j'
						? 'Dank je, ' . h($u->voornaam) . '. Je bent <strong>aangemeld</strong>. Tot dan!'
						: 'Dank je, ' . h($u->voornaam) . '. We hebben genoteerd dat je <strong>niet komt</strong>.' ?>
					<?php if ($u->opmerking !== ''): ?><br/>Je opmerking: <em><?= h($u->opmerking) ?></em><?php endif; ?>
				</div>
				<p>Toch van gedachten veranderd? <a href="<?= h($link($ander)) ?>"><?= $keuze === 'j' ? 'Meld je af' : 'Meld je toch aan' ?></a>.
					Je kunt ook later nog op de andere knop in de mail klikken.</p>

			<?php else: ?>
				<?php if ($fout): ?>
					<div class="alert alert-danger">Het opslaan is niet gelukt. Probeer het later nog eens.</div>
				<?php endif; ?>
				<p>Hallo <?= h($u->voornaam) ?>,</p>
				<?php if ($u->antwoord !== ''): ?>
					<p class="text-muted">Je had eerder geantwoord: <?= $u->antwoord === 'j' ? 'ik kom' : 'ik kom niet' ?>.</p>
				<?php endif; ?>
				<p>Je meldt je <strong><?= $keuze === 'j' ? 'aan' : 'af' ?></strong> voor deze bijeenkomst. Klik op de knop om dit te bevestigen.</p>
				<form method="POST" action="rsvp.php">
					<?= csrf_veld() ?>
					<input type="hidden" name="t" value="<?= h($token) ?>">
					<input type="hidden" name="a" value="<?= h($antw) ?>">
					<div class="form-group">
						<label for="opmerking" style="font-size: 1rem;">Opmerking (niet verplicht)</label>
						<input type="text" class="form-control" id="opmerking" name="opmerking" maxlength="500" value="<?= h($u->opmerking) ?>">
					</div>
					<button type="submit" name="bevestig" value="j"
						class="btn btn-lg <?= $keuze === 'j' ? 'btn-success' : 'btn-danger' ?>">
						Bevestigen: <?= $keuze === 'j' ? 'ik kom' : 'ik kom niet' ?>
					</button>
				</form>
				<p class="mt-4" style="font-size: 1rem;">Verkeerde knop? <a href="<?= h($link($ander)) ?>"><?= $keuze === 'j' ? 'Ik kom niet' : 'Ik kom wel' ?></a></p>
			<?php endif; ?>
		<?php endif; ?>
		</div>
		<div class="col-lg-3"></div>
	</div>
	<div class="row footer">
		<div class="col-lg-3"></div>
		<div class="col-lg-6 text-center my-5">&copy; <?= date("Y") . ' ' . h(LOC_NAME) ?></div>
		<div class="col-lg-3"></div>
	</div>
</div>
</body>
</html>
