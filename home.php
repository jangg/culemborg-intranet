<?php
include_once "config.php";
include_once "class/c_user.php";
include_once "class/c_newsitem_coll.php";
include_once "class/c_postit.php";
include_once "class/c_documenten.php";	// Instelling, voor het kersteffect

function getPostits ()
{
	$postits = array();
	$postits[0] = '';
	$postits[1] = '';
	$postit = new Postit ('id', 1);
	if ($postit->publInd == 'j')
	{
		$postits[0] = '
		<ul>
			<li>
				<a href="' . h($postit->link) . '" style="color: dark; background-color: #da8ff8;">
					<div style="position: absolute; top: 10px;">
						<p style="font-size: 1.0em;">' . Tools::ConvertTS($postit->publDatum) . '</p>
						<p style="font-size: 1.2em; color: rgb(42, 52, 112); text-align: center;">' . Tools::veiligeHtml($postit->titel) . '</p>
						<p style="font-size: 1.0em;">' . Tools::veiligeHtml($postit->tekst) . '</p>
						<p style="font-size: 1.0em; text-align: center;">' . Tools::veiligeHtml($postit->linkTekst) . '</p>
					</div>
				</a>
			</li>
		</ul>
		';
	}
	$postit = new Postit ('id', 2);
	if ($postit->publInd == 'j')
	{
		$postits[1] = '
		<ul>
			<li>
				<a href="' . h($postit->link) . '">
						<p style="font-size: 1.0em;">' . Tools::ConvertTS($postit->publDatum) . '</p>
						<p style="font-size: 1.2em; color: rgb(42, 52, 112); text-align: center;">' . Tools::veiligeHtml($postit->titel) . '</p>
						<p style="font-size: 1.0em;">' . Tools::veiligeHtml($postit->tekst) . '</p>
						<p style="font-size: 1.0em; text-align: center;">' . Tools::veiligeHtml($postit->linkTekst) . '</p>
				</a>
			</li>
		</ul>
		';
	}

	return $postits;
}

/******************************************************/
/****   Lege alinea's en witregels aan het eind van een tekst weghalen (dec 2026)
/****   Summernote maakt na een Enter achter de laatste zin een lege
/****   <p><br></p>; die gaf extra ruimte tussen de tekst en de button.
/******************************************************/

function zonderLegeEinde (string $html): string
{
	if (trim($html) === '') {
		return '';
	}
	// Inlezen met DOMDocument, net als Tools::veiligeHtml(). Dan hoeven we niet
	// te raden hoe de lege regel eruitziet (<p><br></p>, <p><span><br></span></p>,
	// <div>&nbsp;</div>, ...): we kijken gewoon of er nog tekst of een plaatje in zit.
	$doc = new DOMDocument();
	$oud = libxml_use_internal_errors(true);
	$doc->loadHTML('<!DOCTYPE html><html><head><meta charset="utf-8"></head><body><div id="zle">'
		. $html . '</div></body></html>');
	libxml_clear_errors();
	libxml_use_internal_errors($oud);

	$wortel = $doc->getElementById('zle');
	if ($wortel === null) {
		return $html;
	}

	// Van achteren naar voren: lege knopen weghalen tot we iets met inhoud tegenkomen
	while ($wortel->lastChild !== null) {
		$knoop = $wortel->lastChild;
		// Tekst zonder spaties en zonder harde spatie (U+00A0)
		$tekst = trim(str_replace("\u{00A0}", ' ', $knoop->textContent));
		$heeftBeeld = $knoop instanceof DOMElement
			&& ($knoop->nodeName === 'img'
				|| $knoop->getElementsByTagName('img')->length > 0
				|| $knoop->getElementsByTagName('iframe')->length > 0
				|| $knoop->getElementsByTagName('table')->length > 0);
		if ($tekst !== '' || $heeftBeeld) {
			break;
		}
		$wortel->removeChild($knoop);	// lege alinea, <br>, losse spaties, ...
	}

	$uit = '';
	foreach ($wortel->childNodes as $kind) {
		$uit .= $doc->saveHTML($kind);
	}
	return $uit;
}

/******************************************************/
/****   HTML voor één afbeelding bij een nieuwsbericht (dec 2026)
/****   width = breedte in %, positie l/r, marge = ruimte erboven in regels
/****   $onderVorige: true = onder de vorige afbeelding (2e, 3e, ...)
/****   $laatste: true = laatste afbeelding (krijgt 1rem ruimte eronder)
/******************************************************/

function nieuwsFiguur (array $pic, bool $onderVorige = false, bool $laatste = true): string
{
	$width    = max(10, min(100, (int)($pic['width'] ?? 70)));
	$place    = ($pic['positie'] ?? 'r') === 'l' ? 'left' : 'right';
	$marginpl = $place === 'left' ? 'right' : 'left';	// ruimte aan de kant van de tekst
	$margin   = $width !== 100 ? 15 : 0;
	$marge    = max(0, min(10, (float)($pic['marge'] ?? 0)));

	// Ruimte erboven in regelhoogtes. De eenheid "lh" (= 1 regelhoogte) kennen
	// alle nieuwe browsers; een oudere browser slaat die regel over en gebruikt
	// dan de eerste (1 regel = 1,5 rem, de regelhoogte van Bootstrap).
	$m      = rtrim(rtrim(number_format($marge, 2, '.', ''), '0'), '.');
	$mRem   = rtrim(rtrim(number_format($marge * 1.5, 2, '.', ''), '0'), '.');
	$boven  = 'margin-top: ' . $mRem . 'rem; margin-top: ' . $m . 'lh;';

	// Tweede, derde ... afbeelding: niet naast maar ónder de vorige zetten.
	// clear: both laat een zwevende afbeelding pas beginnen onder alle
	// zwevende afbeeldingen erboven (links én rechts).
	if ($onderVorige) {
		$boven .= ' clear: both;';
	}

	// Ruimte onder de afbeelding. Bootstrap geeft een figure 1rem en het
	// plaatje 0,5rem eronder; dat zetten we zelf, zodat de ruimte tussen twee
	// afbeeldingen precies de ingestelde marge is. Alleen de laatste krijgt
	// 1rem (net als een alinea), voor de afstand tot de tekst of de button.
	$boven .= ' margin-bottom: ' . ($laatste ? '1rem' : '0') . ';';

	return '
					<figure class="figure float-' . $place . '"
							style="width: ' . $width . '%; margin-' . $marginpl . ': ' . $margin . 'px; ' . $boven . '">
						<img src="img/' . h($pic['picfile'] ?? '') . '"
							 class="figure-img img-fluid mb-0"
							 alt="' . h(LOC_NAME) . '">
					</figure>';
}

/******************************************************/
/****   functie die HTML voor de berichten maakt
/******************************************************/

function getMsgs ($number, $naam)
{
	/****
	** haal de 10 meest recente artikelen op die intern moeten worden gepubliceerd
	*****/
	
	$arr1 = array (array (0 => 'pubind_intern', 1 => 'j'));
	$arr2 = array (array (0 => 'datetime_pub_intern', 1 => 'ASC'));
	
	$newsitemColl = new Newsitem_coll($arr1, $arr2, 10);
	
	$newsitemHTML = array();
	$n = 0;
	foreach ($newsitemColl->newsitemColl as $newsitem) 
	{
		// Geen 'datum intern' ingevuld (null)? Dan de datum van vandaag ('now').
		$datum = new DateTimeImmutable($newsitem->datetime_pub_intern ?? 'now');

		$newsitemHTML[$n] = '
					<h3 class="bluefont">' . Tools::veiligeHtml($newsitem->titel) . '</h3>
					<h5 class="bluefont">' . Tools::nlDatumLang($datum) . '</h5>';

		// ── Afbeeldingen (dec 2026) ─────────────────────────────
		// Alle afbeeldingen staan vóór de tekst, onder elkaar: de eerste
		// bovenaan, elke volgende onder de vorige (clear: both), met de
		// ingestelde ruimte erboven. De tekst loopt ernaast.
		$aantal = count($newsitem->pics);
		foreach (array_values($newsitem->pics) as $nr => $pic) {
			$newsitemHTML[$n] .= nieuwsFiguur($pic, $nr > 0, $nr === $aantal - 1);
		}

		$newsitemHTML[$n] .=
					zonderLegeEinde(Tools::opmaakHtml($newsitem->tekst_kort));	// HTML uit Summernote, gefilterd

		// Pas verder onder de tekst én onder de laatste afbeelding,
		// wat het laagst eindigt. Daarna komt de button (als die er is).
		// De laatste alinea of afbeelding heeft al 1rem marge eronder;
		// met 0,5rem erbij is de ruimte tot de button één regel (1,5rem).
		$newsitemHTML[$n] .= '<div style="clear: both; padding-top: 0.5rem;"></div>';

		if ($newsitem->tekst_knop <> '' && $newsitem->link_knop <> '')
		{
			$newsitemHTML[$n] .= '
			<p><a class="btn btn-primary" href="' . h($newsitem->link_knop) . '" role="button">' . h($newsitem->tekst_knop) . ' &raquo;</a></p>';
		}

		$n++;
	}
	return $newsitemHTML;
}

/************************
Dit stukje is nodig om misbruik van de website voorkomen
*************************/
if (!isset($_SESSION["username"])) {
  header("location:index.php");
  exit();
}
if (isset($_SESSION["userid"])) {
  $curr_user = new User("id", $_SESSION["userid"]);
} else {
  $curr_user = new User();
}
/**********************/

/* haal de filenames van de fotootjes op */

$list = scandir("fotoos_person", SCANDIR_SORT_NONE);
$i = 0;
foreach ($list as $naam)
{ 
	if (substr($naam, 0, 1) == '.' || $naam == 'thumbs')
	{
		unset($list[$i]);
	}
	$i++;
}

shuffle($list);

//print_r($list);
$newsMsgs = getMsgs(10, $curr_user->voornaam);
$postits = getPostits ();

?>
<?php $kerst = Instelling::kerstActief(); ?>
<!DOCTYPE HTML>
<html lang="nl-NL">

<head>
	<?php include "includes/head.php"; ?>
	<!-- Custom styles for this page -->
	<link href="css/jumbotron.css" rel="stylesheet" type="text/css">
	<link href="css/sticky_notes.css" rel="stylesheet" type="text/css">
	<link href="https://fonts.googleapis.com/css2?family=Gloria+Hallelujah&display=swap" rel="stylesheet">
	<link href='https://fonts.googleapis.com/css?family=Josefin+Sans:300,400,600' rel='stylesheet' type='text/css'>
	<link href='https://fonts.googleapis.com/css?family=Parisienne' rel='stylesheet' type='text/css'>

	<?php if ($kerst): /* kersteffect: in te stellen via Beheer > Kersteffect (dec 2026) */ ?>
	<link href="css/kerst.css" rel="stylesheet" type="text/css">
	<?php endif; ?>
</head>
	<body class="bodystyle<?= $kerst ? ' kerst' : '' ?>">
	<main style="position: relative;">
		<div class="scroll-down"></div>
		
		<?php include "includes/navbar.php"; ?>
		<?php
		// Max 18 foto's, willekeurig gekozen
		$fotos = array_values(array_slice($list, 0, 18));
		$aantal = count($fotos);
		
		if ($aantal > 0):
			if ($aantal < 10):
				// 1 rij met alle foto's
				$rijen = [$fotos];
			else:
				// 2 rijen: verdeel zo gelijk mogelijk
				$rij1aantal = (int)ceil($aantal / 2);
				$rijen = [
					array_slice($fotos, 0, $rij1aantal),
					array_slice($fotos, $rij1aantal),
				];
			endif;
		?>
		<div class="container mb-4">
			<?php foreach ($rijen as $rij): ?>
			<div class="row">
				<?php foreach ($rij as $foto): ?>
				<div class="col p-0 m-0">
					<img src="fotoos_person/<?= htmlspecialchars($foto) ?>"
						 alt="<?= htmlspecialchars($foto) ?>"
						 width="100%">
				</div>
				<?php endforeach; ?>
			</div>
			<?php endforeach; ?>
		</div>
		<?php endif; ?>
			
		<div class="container my-0" id="sticky">
			<div class="row my-0">
				<div class="col-md-4 d-md-block" id="sticky-right">
					<?php echo $postits[0]; // al veilige HTML: opgebouwd in getPostits() met Tools::veiligeHtml() en h() ?>
				</div>
				<div class="col-md-4 d-none d-md-block">
					<img src="logos/<?php echo LOC_LOGO; ?>" class="mx-auto d-block mb-5" style="height: 180px;">
				</div>
				<div class="col-md-4 d-md-block" id="sticky-left">
					<?php echo $postits[1]; // al veilige HTML: opgebouwd in getPostits() met Tools::veiligeHtml() en h() ?>
				</div>

				<!-- <div class="row">
				<h1 class="text-center" style="font-family: Parisienne; font-size: 4em; color:#2a3470; text-shadow: 2px 2px 8px #ffffff;">Een gelukkig en vooral gezond 2027!</h1>
				</div> -->
			</div>
		</div>
		<!-- Main jumbotron for a primary marketing message or call to action -->
		<!-- <div class="jumbotron"> -->

		<?php 
			for ($i = count($newsMsgs) - 1; $i > count($newsMsgs) - 10 && $i >= 0; $i = $i - 2) {
			$naam = $curr_user->voornaam;
			echo '
				<div class="articles container">
				<div class="row py-4 border-top border-primary">
					<div class="col-md-6">
					';
			echo $newsMsgs[$i];
			echo '				
				</div>
				<div class="col-md">
					';
			if ($i > 0)
			{
				echo $newsMsgs[$i - 1];		
			}
			echo '
						</div>
					</div>
				</div>				
				';
			} 
		?>
		<!-- einde jumbotron -->
		
		<div class="container border-top border-primary">
			<hr>
			<!-- Example row of columns -->
			<div class="row">
				<div class="col-md-4">
					<h2 class="bluefont">Wie is wie?</h2>
					<p>Hier vind je foto's en wat informatie over de mensen die zich belangeloos inzetten voor <?php echo LOC_NAME ?>.</p>
					<p>Sta je er niet bij of wil je iets wijzigen aan je eigen kaartje? Laat het dan weten aan de ICT-coördinator, b.v. per <a href="mailto:support@jobhulpculemborg.nl">email.</a>.</p>
					<p><a class="btn btn-secondary" href="faces.php" role="button">Laat maar zien &raquo;</a></p>
				</div>
				<div class="col-md-4">
					<h2 class="bluefont">Forum</h2>
					<p>Het forum is de besloten online plaats waar je de andere vrijwilligers vragen kunt stellen en discussies met anderen kunt voeren. Het intranet is nadrukkelijk niet toegankelijk voor Werkzoekenden, wel voor Maatjes, zodat enige vrijheid mogelijk is. Maar houd je uiteraard wel aan de fatsoensnormen.</p>
					<p><a class="btn btn-secondary" href="forum/overz_forum.php" role="button">Laat maar zien &raquo;</a></p>
				</div>
				<div class="col-md-4">
					<h2 class="bluefont">Agenda</h2>
					<p>Wanneer zijn er bijeenkomsten, wanneer en waar worden jobgroup-meetingen gehouden, etc.</p>
					<p>Het is altijd handig om te weten wanneer er bepaalde zaken plaatsvinden in de toekomst. Een agenda-overzicht helpt daarbij.
					<p><a class="btn btn-secondary" href="agenda.php" role="button">Laat maar zien &raquo;</a></p>
				</div>
			</div>
		</div> <!-- /container -->
	</main>

	<?php include "includes/footer.php"; ?>
	<?php if ($kerst): ?><div class="snow"></div><?php endif; ?>
</body>

</html>