<?php
include_once('config.php');
include_once('class/c_user.php');
include_once('class/c_maatje.php');
include_once('class/c_bijeenkomst.php');
include_once('class/c_uitnodiging.php');

/* ------------------------------------------------------------------
 * Bijeenkomst beheren (dec 2026) — alleen voor de beheerder (menu: Beheer > Bijeenkomsten)
 *
 * 1. Gegevens: titel, datum, tijden, locatie, tekst
 * 2. Genodigden: iedereen in de tabel maatje met een account (zelfde groep als
 *    het Systeem-scherm). Wie type 'mtj' heeft staat bij "Maatjes" en is bij een
 *    nieuwe bijeenkomst aangevinkt; de anderen (bijv. externen) staan apart en
 *    zijn niet aangevinkt.
 * 3. Mail versturen: aan alle genodigden, of als herinnering alleen aan
 *    wie nog niet heeft gereageerd. In de mail staan twee knoppen
 *    (Ja, ik kom / Nee, ik kom niet) met een persoonlijke link naar rsvp.php.
 * 4. Verwijderen
 *
 * bijeenkomst_beheer.php          = nieuwe bijeenkomst
 * bijeenkomst_beheer.php?id=12    = bestaande bijeenkomst
 * ------------------------------------------------------------------ */
require_recht('beheerder');
$curr_user = new User('id', $_SESSION['userid']);
$mijnId    = (int)$_SESSION['userid'];

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
if ($id)
{
	$b = Bijeenkomst::lees($id);
	if (!$b)
	{
		$_SESSION['bijeenkomst_melding'] = ['warning', 'Deze bijeenkomst bestaat niet (meer).'];
		header('location: bijeenkomsten.php');
		exit();
	}
}
else
	$b = new Bijeenkomst();

// Iedereen die je kunt uitnodigen: alle maatjes met een account, in twee groepen
$kandidaten = Maatje::metGebruiker();
$groepen = ['Maatjes' => [], 'Externen en overigen' => []];
foreach ($kandidaten as $k)
	$groepen[$k['type'] === 'mtj' ? 'Maatjes' : 'Externen en overigen'][] = $k;
$kandidaatIds = array_map(fn($k) => (int)$k['user_id'], $kandidaten);
$maatjeIds    = array_map(fn($k) => (int)$k['user_id'], $groepen['Maatjes']);

function naarZelf (int $id, string $soort, string $tekst): void
{
	// Melding in de sessie en terug naar deze pagina (Post/Redirect/Get)
	$_SESSION['bijeenkomst_melding'] = [$soort, $tekst];
	header('location: bijeenkomst_beheer.php?id=' . $id);
	exit();
}

function maakMail (Bijeenkomst $b, string $voornaam, string $jaUrl, string $neeUrl, string $extra = '', bool $herinnering = false): string
{
	// De knoppen zijn een tabel met inline stijlen: de enige manier waarop
	// ze er ook in Outlook als knop uitzien. Echte <button>s en <form>s
	// werken in de meeste mailprogramma's niet.
	$knop = fn($url, $kleur, $label) =>
		'<td style="background:' . $kleur . ';border-radius:5px;padding:12px 24px;">'
		. '<a href="' . h($url) . '" style="color:#ffffff;text-decoration:none;font-weight:bold;font-family:Arial,sans-serif;font-size:16px;">'
		. $label . '</a></td>';
	return '<html><head></head><body style="font-family:Arial,sans-serif;font-size:15px;">'
		. $extra
		. '<p>Beste ' . h($voornaam) . ',</p>'
		. ($herinnering	// dec 2026: alleen in een herinnering
			? '<p><strong>Je hebt nog niet gereageerd op deze uitnodiging.</strong> Laat je even weten of je komt?</p>'
			: '')
		. '<p><strong>' . h($b->titel) . '</strong><br/>'
		. h(ucfirst($b->wanneerTekst()))
		. ($b->locatie !== '' ? '<br/>' . h($b->locatie) : '') . '</p>'
		. Bijeenkomst::alineasHtml($b->tekst)
		. '<p><strong>Kom je?</strong></p>'
		. '<table role="presentation" cellspacing="0" cellpadding="0" border="0"><tr>'
		. $knop($jaUrl, '#2e7d32', 'Ja, ik kom')
		. '<td width="16">&nbsp;</td>'
		. $knop($neeUrl, '#c62828', 'Nee, ik kom niet')
		. '</tr></table>'
		. '<p style="font-size:13px;color:#555;">Na het klikken op een knop opent een pagina van het intranet. '
		. 'Daar kun je nog een opmerking toevoegen en klik je op <em>Bevestigen</em>. Inloggen is niet nodig.<br/>'
		. 'Van gedachten veranderd? Klik dan gewoon op de andere knop in deze mail.<br/>'
		. 'Deze knoppen zijn persoonlijk. Stuur deze mail daarom niet door.</p>'
		. '<p>Met vriendelijke groet,<br/>' . h(LOC_NAME) . '</p>'
		. '</body></html>';
}

$fouten = [];

/* ---------- 1 + 2. Gegevens en genodigden opslaan ---------- */
if (isset($_POST['opslaan']))
{
	$b->titel     = trim((string)($_POST['titel'] ?? ''));
	$b->datum     = (string)($_POST['datum'] ?? '');
	$b->begintijd = (string)($_POST['begintijd'] ?? '');
	$b->eindtijd  = (string)($_POST['eindtijd'] ?? '');
	$b->locatie   = trim((string)($_POST['locatie'] ?? ''));
	$b->tekst     = trim((string)($_POST['tekst'] ?? ''));
	// Alleen ids van mensen in de lijst; array_intersect houdt de waarden die in beide lijsten staan
	$genodigdenPost = array_values(array_intersect(array_map('intval', (array)($_POST['genodigden'] ?? [])), $kandidaatIds));

	$d = DateTimeImmutable::createFromFormat('!Y-m-d', $b->datum);
	if ($b->titel === '')
		$fouten[] = 'Vul een titel in.';
	if (!$d || $d->format('Y-m-d') !== $b->datum)
		$fouten[] = 'Vul een geldige datum in.';
	foreach (['begintijd' => 'De begintijd', 'eindtijd' => 'De eindtijd'] as $veld => $naam)
		if ($b->$veld !== '' && !preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $b->$veld))
			$fouten[] = $naam . ' is geen geldige tijd (bijvoorbeeld 19:30).';

	if (!$fouten)
	{
		$nieuw = $b->id === NULL;
		if (!$b->opslaan($mijnId))
			$fouten[] = 'Opslaan is niet gelukt. Is de migratie (tabellen bijeenkomst en uitnodiging) gedraaid?';
		elseif (!Uitnodiging::zetGenodigden($b->id, $genodigdenPost))
			naarZelf($b->id, 'warning', 'De gegevens zijn opgeslagen, maar de genodigden niet.');
		else
			naarZelf($b->id, 'success', $nieuw
				? 'De bijeenkomst is gemaakt met ' . count($genodigdenPost) . ' genodigden. Verstuur nu de uitnodiging (onderaan).'
				: 'Opgeslagen.');
	}
}

/* ---------- 3. Mail versturen ---------- */
if ($b->id && (isset($_POST['test']) || isset($_POST['versturen'])))
{
	$onderwerp = trim((string)($_POST['onderwerp'] ?? ''));
	$soort     = ($_POST['soort'] ?? '') === 'herinnering' ? 'herinnering' : 'alle';
	$_SESSION['bijeenkomst_mailform'] = ['onderwerp' => $onderwerp, 'soort' => $soort];
	if ($onderwerp === '')
		naarZelf($b->id, 'danger', 'Vul een onderwerp in.');
	// Dec 2026: een herinnering is in de inbox herkenbaar aan [HERINNERING] voor het onderwerp.
	// Heeft de beheerder het er zelf al voor gezet, dan niet nog een keer.
	$mailOnderwerp = $onderwerp;
	if ($soort === 'herinnering' && stripos($onderwerp, '[HERINNERING]') === false)
		$mailOnderwerp = '[HERINNERING] ' . $onderwerp;
	if ($b->isVoorbij())
		naarZelf($b->id, 'danger', 'Deze bijeenkomst is voorbij; er wordt geen mail meer verstuurd.');

	set_time_limit(0);	// veel mails versturen kan langer duren dan de standaard 30 seconden
	$testmodus = defined('MAIL_TESTMODUS') && MAIL_TESTMODUS === true;
	$regels = [];

	if (isset($_POST['test']))
	{
		// Testmail naar jezelf. Ben je zelf uitgenodigd, dan werken de knoppen echt (voor jouw eigen
		// antwoord). Zo niet, dan openen ze de aanmeldpagina op het intranet.
		$eigen = Uitnodiging::vanGebruiker($b->id, $mijnId);
		$token = $eigen ? $eigen->maakToken() : NULL;
		if ($token)
		{
			$ja  = LOC_WEBSITE . '/rsvp.php?t=' . $token . '&a=ja';
			$nee = LOC_WEBSITE . '/rsvp.php?t=' . $token . '&a=nee';
			$extra = '';
		}
		else
		{
			$ja = $nee = LOC_WEBSITE . '/bijeenkomst.php?id=' . $b->id;
			$extra = '<p style="background:#fff3cd;padding:8px;">TESTMAIL. Je bent zelf niet uitgenodigd, '
				   . 'daarom openen de knoppen de aanmeldpagina op het intranet.</p>';
		}
		$ok = Tools::MailRoom($curr_user->voornaam, $curr_user->emailadres, '[TEST] ' . $mailOnderwerp,
							   maakMail($b, $curr_user->voornaam, $ja, $nee, $extra, $soort === 'herinnering'));
		Tools::closeMailer();
		if ($testmodus)
			$regels[] = '<strong>Testmodus staat aan</strong> (MAIL_TESTMODUS in includes/configDB.php): er is géén mail verstuurd. '
					  . 'Knop <em>Ja</em>: <a href="' . h($ja) . '" target="_blank">' . h($ja) . '</a><br/>'
					  . 'Knop <em>Nee</em>: <a href="' . h($nee) . '" target="_blank">' . h($nee) . '</a>';
		else
			$regels[] = $ok ? 'De testmail is naar ' . h($curr_user->emailadres) . ' verstuurd.' : 'De testmail kon niet worden verstuurd.';
		naarZelf($b->id, $ok ? 'info' : 'danger', implode('<br/>', $regels));
	}

	// Echt versturen
	$ok = 0; $mislukt = []; $geenAdres = [];
	foreach (Uitnodiging::lijstVoor($b->id) as $u)
	{
		if ($soort === 'herinnering' && $u->antwoord !== '')
			continue;	// heeft al gereageerd
		if (!filter_var($u->emailadres, FILTER_VALIDATE_EMAIL))
		{
			$geenAdres[] = $u->naam();
			continue;
		}
		$token = $u->maakToken();
		if ($token === NULL)
		{
			$mislukt[] = $u->naam();
			continue;
		}
		$link = LOC_WEBSITE . '/rsvp.php?t=' . $token;
		if (Tools::MailRoom($u->voornaam, $u->emailadres, $mailOnderwerp, maakMail($b, $u->voornaam, $link . '&a=ja', $link . '&a=nee', '', $soort === 'herinnering')))
		{
			$u->markeerGemaild();
			$ok++;
		}
		else
			$mislukt[] = $u->naam();
	}
	Tools::closeMailer();

	$regels[] = ($testmodus ? '<strong>Testmodus</strong>: niets echt verstuurd. Zou zijn verstuurd: ' : 'Verstuurd: ')
			  . '<strong>' . $ok . '</strong> ' . ($soort === 'herinnering' ? 'herinnering(en) aan wie nog niet had gereageerd.' : 'uitnodiging(en).');
	if ($mislukt)
		$regels[] = 'Niet gelukt bij: ' . h(implode(', ', $mislukt));
	if ($geenAdres)
		$regels[] = 'Geen (geldig) e-mailadres: ' . h(implode(', ', $geenAdres));
	unset($_SESSION['bijeenkomst_mailform']);
	naarZelf($b->id, $mislukt ? 'warning' : 'success', implode('<br/>', $regels));
}

/* ---------- 4. Verwijderen ---------- */
if ($b->id && isset($_POST['verwijderen']))
{
	$b->verwijder();
	$_SESSION['bijeenkomst_melding'] = ['success', 'De bijeenkomst "' . h($b->titel) . '" is verwijderd.'];
	header('location: bijeenkomsten.php');
	exit();
}

/* ---------- Pagina tonen ---------- */
$melding = $_SESSION['bijeenkomst_melding'] ?? NULL;
unset($_SESSION['bijeenkomst_melding']);

// Huidige genodigden, per user_id (zodat we per maatje snel kunnen opzoeken)
$genodigden = [];
if ($b->id)
	foreach (Uitnodiging::lijstVoor($b->id) as $u)
		$genodigden[$u->user_id] = $u;
$alGemaild = (bool)array_filter($genodigden, fn($u) => $u->datetime_mail !== NULL);

// Na een fout in het formulier de aangevinkte genodigden van het formulier tonen; anders:
// nieuwe bijeenkomst = iedereen aangevinkt, bestaande = de huidige genodigden.
if (isset($_POST['opslaan']))
	$aangevinkt = $genodigdenPost;
else
	$aangevinkt = $b->id ? array_keys($genodigden) : $maatjeIds;

$mailform  = $_SESSION['bijeenkomst_mailform'] ?? NULL;
unset($_SESSION['bijeenkomst_mailform']);
$onderwerp = $mailform['onderwerp'] ?? ($b->id ? 'Uitnodiging: ' . $b->titel . ' op ' . $b->datumTekst() : '');
$soort     = $mailform['soort'] ?? ($alGemaild ? 'herinnering' : 'alle');
$tijd      = fn($t) => $t ? substr($t, 0, 5) : '';
?>
<!DOCTYPE HTML>
<html lang="nl-NL">
<head>
	<?php include('includes/head.php'); ?>
	<link href="css/jumbotron.css" rel="stylesheet" type="text/css">
	<style>
		.genodigden { columns: 3 220px; }
		.genodigden .form-check { break-inside: avoid; }
	</style>
	<script>
	$(function () {
		$('#alles-aan').on('click', () => $('.genodigde').prop('checked', true));
		$('#alle-maatjes').on('click', () => { $('.genodigde').prop('checked', false); $('.genodigde.maatje').prop('checked', true); });
		$('#alles-uit').on('click', () => $('.genodigde').prop('checked', false));
		// Waarschuwing als je iemand uitvinkt die al heeft geantwoord: zijn antwoord verdwijnt dan.
		$('#gegevens').on('submit', function () {
			const weg = $('.genodigde:not(:checked)').filter((i, el) => $(el).data('antwoord')).map((i, el) => $(el).data('naam')).get();
			return weg.length === 0 || confirm('Deze mensen hebben al geantwoord en worden van de lijst gehaald:\n'
				+ weg.join('\n') + '\n\nDoorgaan?');
		});
	});
	</script>
</head>
<body class="bodystyle">
<?php include('includes/navbar.php'); ?>
<div class="jumbotron">
	<div class="container my-5">
		<p><a href="bijeenkomsten.php">&larr; Alle bijeenkomsten</a>
			<?php if ($b->id): ?><a href="bijeenkomst.php?id=<?= (int)$b->id ?>" class="ml-3">Aanmeldlijst bekijken</a><?php endif; ?></p>
		<h1 class="mb-4"><?= $b->id ? 'Bijeenkomst beheren' : 'Nieuwe bijeenkomst' ?></h1>

		<?php if ($melding): ?>
			<div class="alert alert-<?= h($melding[0]) ?>"><?= $melding[1] /* bevat al veilige HTML */ ?></div>
		<?php endif; ?>
		<?php foreach ($fouten as $fout): ?>
			<div class="alert alert-danger"><?= h($fout) ?></div>
		<?php endforeach; ?>

		<!-- 1 + 2. Gegevens en genodigden -->
		<form method="POST" action="bijeenkomst_beheer.php<?= $b->id ? '?id=' . (int)$b->id : '' ?>" id="gegevens">
			<?= csrf_veld() ?>
			<input type="hidden" name="id" value="<?= (int)$b->id ?>">
			<div class="form-group">
				<label for="titel">Titel</label>
				<input type="text" class="form-control" id="titel" name="titel" required maxlength="150" value="<?= h($b->titel) ?>"
					placeholder="bijvoorbeeld Maatjesavond, Training gesprekstechniek, Nieuwjaarsborrel">
			</div>
			<div class="form-row">
				<div class="form-group col-md-4">
					<label for="datum">Datum</label>
					<input type="date" class="form-control" id="datum" name="datum" required value="<?= h($b->datum) ?>">
				</div>
				<div class="form-group col-md-2">
					<label for="begintijd">Van</label>
					<input type="time" class="form-control" id="begintijd" name="begintijd" value="<?= h($tijd($b->begintijd)) ?>">
				</div>
				<div class="form-group col-md-2">
					<label for="eindtijd">Tot</label>
					<input type="time" class="form-control" id="eindtijd" name="eindtijd" value="<?= h($tijd($b->eindtijd)) ?>">
				</div>
				<div class="form-group col-md-4">
					<label for="locatie">Waar</label>
					<input type="text" class="form-control" id="locatie" name="locatie" maxlength="200" value="<?= h($b->locatie) ?>">
				</div>
			</div>
			<div class="form-group">
				<label for="tekst">Tekst (in de mail en op de aanmeldpagina)</label>
				<textarea class="form-control" id="tekst" name="tekst" rows="6"><?= h($b->tekst) ?></textarea>
				<small class="form-text text-muted">Gewone tekst. Een witregel begint een nieuwe alinea.</small>
			</div>

			<h4 class="mt-4">Genodigden</h4>
			<p>
				<button type="button" class="btn btn-sm btn-outline-secondary" id="alle-maatjes">Alle maatjes</button>
				<button type="button" class="btn btn-sm btn-outline-secondary" id="alles-aan">Iedereen</button>
				<button type="button" class="btn btn-sm btn-outline-secondary" id="alles-uit">Niemand</button>
				<small class="text-muted ml-2">Iedereen met een account (zoals op het Systeem-scherm). Achter de naam staat het antwoord, als dat er al is.</small>
			</p>
			<?php foreach ($groepen as $groep => $leden): if (!$leden) continue; ?>
			<h6><?= h($groep) ?> (<?= count($leden) ?>)</h6>
			<div class="genodigden mb-4 bg-white p-3">
			<?php foreach ($leden as $m):
				$mid = (int)$m['user_id'];
				$u = $genodigden[$mid] ?? NULL;
				$naam = trim(preg_replace('/\s+/', ' ', $m['voornaam'] . ' ' . $m['tussenvoegsels'] . ' ' . $m['achternaam'])); ?>
				<div class="form-check">
					<input type="checkbox" class="form-check-input genodigde<?= $m['type'] === 'mtj' ? ' maatje' : '' ?>" id="g<?= $mid ?>" name="genodigden[]" value="<?= $mid ?>"
						data-naam="<?= h($naam) ?>" data-antwoord="<?= h($u->antwoord ?? '') ?>"
						<?= in_array($mid, $aangevinkt, true) ? 'checked' : '' ?>>
					<label class="form-check-label" for="g<?= $mid ?>"><?= h($naam) ?>
						<?php if ($u && $u->antwoord === 'j'): ?><span class="badge badge-success">komt</span>
						<?php elseif ($u && $u->antwoord === 'n'): ?><span class="badge badge-danger">komt niet</span><?php endif; ?>
						<?php if ($m['type'] !== 'mtj'): ?><small class="text-muted">(<?= h($m['type'] === 'ext' ? 'extern' : ($m['type'] ?: 'geen type')) ?>)</small><?php endif; ?>
						<?php if (!filter_var((string)$m['emailadres'], FILTER_VALIDATE_EMAIL)): ?>
							<small class="text-danger" title="Krijgt geen mail">geen e-mail</small>
						<?php endif; ?>
					</label>
				</div>
			<?php endforeach; ?>
			</div>
			<?php endforeach; ?>
			<button type="submit" name="opslaan" value="j" class="btn btn-primary"><?= $b->id ? 'Opslaan' : 'Bijeenkomst maken' ?></button>
		</form>

		<?php if ($b->id && !$b->isVoorbij()): ?>
		<!-- 3. Mail versturen -->
		<hr class="my-5">
		<h4>Uitnodiging per mail</h4>
		<p>De mail bevat de gegevens zoals ze <strong>opgeslagen</strong> zijn, met twee knoppen: <em>Ja, ik kom</em> en <em>Nee, ik kom niet</em>.
		   Het antwoord verschijnt meteen op de <a href="bijeenkomst.php?id=<?= (int)$b->id ?>">aanmeldlijst</a>.
		   De knoppen werken tot en met de dag van de bijeenkomst.</p>
		<form method="POST" action="bijeenkomst_beheer.php?id=<?= (int)$b->id ?>">
			<?= csrf_veld() ?>
			<input type="hidden" name="id" value="<?= (int)$b->id ?>">
			<div class="form-group">
				<label for="onderwerp">Onderwerp</label>
				<input type="text" class="form-control" id="onderwerp" name="onderwerp" required maxlength="150" value="<?= h($onderwerp) ?>">
			</div>
			<p class="mb-1">Aan wie?</p>
			<div class="form-check">
				<input type="radio" class="form-check-input" id="soort_alle" name="soort" value="alle" <?= $soort === 'alle' ? 'checked' : '' ?>>
				<label class="form-check-label" for="soort_alle"><strong>Alle genodigden</strong> (<?= count($genodigden) ?>).
					Wie al heeft geantwoord, houdt zijn antwoord.</label>
			</div>
			<div class="form-check mb-2">
				<input type="radio" class="form-check-input" id="soort_herinnering" name="soort" value="herinnering" <?= $soort === 'herinnering' ? 'checked' : '' ?>>
				<label class="form-check-label" for="soort_herinnering"><strong>Herinnering:</strong> alleen wie nog niet heeft gereageerd
					(<?= count(array_filter($genodigden, fn($u) => $u->antwoord === '')) ?>).
					Het onderwerp begint dan met [HERINNERING] en in de mail staat dat diegene nog niet heeft gereageerd.</label>
			</div>
			<p class="text-muted"><small>Een testmail gaat alleen naar jou (<?= h($curr_user->emailadres) ?>).
				<?= $alGemaild ? 'Er is voor deze bijeenkomst al eerder mail verstuurd.' : 'Er is voor deze bijeenkomst nog geen mail verstuurd.' ?></small></p>
			<button type="submit" name="test" value="j" class="btn btn-secondary">Testmail naar mijzelf</button>
			<button type="submit" name="versturen" value="j" class="btn btn-primary"
				onclick="return confirm(document.getElementById('soort_herinnering').checked
					? 'Herinnering versturen aan iedereen die nog niet heeft gereageerd?'
					: 'Uitnodiging versturen aan ALLE genodigden?');">Versturen</button>
		</form>
		<?php endif; ?>

		<?php if ($b->id): ?>
		<!-- 4. Verwijderen -->
		<hr class="my-5">
		<form method="POST" action="bijeenkomst_beheer.php?id=<?= (int)$b->id ?>"
			onsubmit="return confirm('Bijeenkomst verwijderen? De links in de verstuurde mails werken dan niet meer.');">
			<?= csrf_veld() ?>
			<input type="hidden" name="id" value="<?= (int)$b->id ?>">
			<button type="submit" name="verwijderen" value="j" class="btn btn-outline-danger btn-sm">Bijeenkomst verwijderen</button>
		</form>
		<?php endif; ?>
	</div>
</div>
<?php include('includes/footer.php'); ?>
</body>
</html>
