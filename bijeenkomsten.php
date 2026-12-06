<?php
include_once('config.php');
include_once('class/c_user.php');
include_once('class/c_bijeenkomst.php');

/* ------------------------------------------------------------------
 * Overzicht van bijeenkomsten (dec 2026)
 *
 * Komende bijeenkomsten (of met ?voorbij=1 de voorbije), met de aantallen
 * aanmeldingen en je eigen antwoord. Klik door naar de aanmeldlijst
 * (bijeenkomst.php). De beheerder ziet hier ook de knop Nieuwe bijeenkomst
 * en per bijeenkomst een potloodje naar bijeenkomst_beheer.php
 * (menu: Beheer > Bijeenkomsten).
 * ------------------------------------------------------------------ */
require_login();
$curr_user = new User('id', $_SESSION['userid']);

$voorbij = isset($_GET['voorbij']);
$lijst   = Bijeenkomst::lijst($voorbij, (int)$_SESSION['userid']);
$magBeheren = heeft_recht('beheerder');	// bijeenkomsten maken en beheren: alleen de beheerder

$melding = $_SESSION['bijeenkomst_melding'] ?? NULL;
unset($_SESSION['bijeenkomst_melding']);

function antwoordBadge (?string $antwoord): string
{
	// NULL = niet uitgenodigd
	if ($antwoord === NULL) return '<span class="text-muted">niet uitgenodigd</span>';
	if ($antwoord === 'j')  return '<span class="badge badge-success">Ik kom</span>';
	if ($antwoord === 'n')  return '<span class="badge badge-danger">Ik kom niet</span>';
	return '<span class="badge badge-secondary">Nog niet gereageerd</span>';
}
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
		<h1 class="mb-4"><?= $voorbij ? 'Voorbije bijeenkomsten' : 'Bijeenkomsten' ?></h1>

		<?php if ($melding): ?>
			<div class="alert alert-<?= h($melding[0]) ?>"><?= $melding[1] /* bevat al veilige HTML */ ?></div>
		<?php endif; ?>

		<p>
			<?php if ($voorbij): ?>
				<a href="bijeenkomsten.php">&larr; Komende bijeenkomsten</a>
			<?php else: ?>
				Klik op een bijeenkomst om je aan of af te melden en te zien wie er komen.
				<a href="bijeenkomsten.php?voorbij=1" class="ml-2">Voorbije bijeenkomsten</a>
			<?php endif; ?>
		</p>

		<?php if ($magBeheren && !$voorbij): ?>
			<p><a href="bijeenkomst_beheer.php" class="btn btn-primary">Nieuwe bijeenkomst</a></p>
		<?php endif; ?>

		<?php if (!$lijst): ?>
			<p><em><?= $voorbij ? 'Er zijn geen voorbije bijeenkomsten.' : 'Er zijn op dit moment geen bijeenkomsten gepland.' ?></em></p>
		<?php else: ?>
			<table class="table table-sm bg-white">
				<thead>
					<tr>
						<th>Wanneer</th>
						<th>Bijeenkomst</th>
						<th>Waar</th>
						<th>Aanmeldingen</th>
						<th>Jij</th>
						<?php if ($magBeheren): ?><th></th><?php endif; ?>
					</tr>
				</thead>
				<tbody>
				<?php foreach ($lijst as $b): ?>
					<tr>
						<td><?= h(ucfirst($b->wanneerTekst())) ?></td>
						<td><a href="bijeenkomst.php?id=<?= (int)$b->id ?>"><strong><?= h($b->titel) ?></strong></a></td>
						<td><?= h($b->locatie) ?></td>
						<td class="text-nowrap">
							<span class="text-success"><?= $b->aantalJa ?> ja</span> &middot;
							<span class="text-danger"><?= $b->aantalNee ?> nee</span> &middot;
							<span class="text-muted"><?= $b->aantalOpen ?> nog niet</span>
						</td>
						<td><?= antwoordBadge($b->mijnAntwoord) ?></td>
						<?php if ($magBeheren): ?>
							<td><a href="bijeenkomst_beheer.php?id=<?= (int)$b->id ?>" title="Beheer: gegevens, genodigden, mail"><i class="fa-solid fa-pen"></i></a></td>
						<?php endif; ?>
					</tr>
				<?php endforeach; ?>
				</tbody>
			</table>
		<?php endif; ?>
	</div>
</div>
<?php include('includes/footer.php'); ?>
</body>
</html>
