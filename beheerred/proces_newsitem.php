<?php
include_once('../config.php');
include_once('../class/c_user.php');
include_once('../class/c_newsitem.php');

/************************
Dit stukje is nodig om misbruik van de website voorkomen
*************************/
if (!isset($_SESSION['username'])) {
	header('location:../index.php');
	exit();
}
// Rechtencontrole (zie includes/rechten.php)
require_recht('redactie');
/**********************/

if (isset($_POST['backNiBut']) && $_POST['backNiBut'] === 'back') {
	header('Location: overz_newsitems.php');
	exit();
}

if (isset($_POST['saveNiBut']) && $_POST['saveNiBut'] === 'bewaar') {

	$date = new DateTime();
	if ((string)($_SESSION['newsitem_id'] ?? '0') === '0') {
		// Nieuw nieuwsbericht
		$newsitem_nw = new Newsitem();
		$newsitem_nw->datetime_created  = $date->format('Y-m-d H:i:s');
	} else {
		// Bestaand nieuwsbericht
		$newsitem_nw = new Newsitem('id', (int)$_SESSION['newsitem_id']);
	}
	$newsitem_nw->datetime_modified = $date->format('Y-m-d H:i:s');

	// ── Tekstvelden ────────────────────────────────────────────
	$newsitem_nw->id_user_created    = (int)$_SESSION['userid'];
	$newsitem_nw->titel              = trim($_POST['titel']             ?? '');
	$newsitem_nw->subtitel           = trim($_POST['subtitel']          ?? '');
	$newsitem_nw->tekst              = $_POST['tekst']                  ?? '';
	$newsitem_nw->tekst_kort         = $_POST['tekst_kort']             ?? '';
	$newsitem_nw->tekst_samenvatting = $_POST['tekst_samenvatting']     ?? '';
	$newsitem_nw->tekst_knop         = trim($_POST['tekst_knop']        ?? '');
	$newsitem_nw->link_knop          = trim($_POST['link_knop']         ?? '');

	// ── Publicatie intern ──────────────────────────────────────
	$newsitem_nw->pubind_intern = isset($_POST['pubind_intern']) ? 'j' : 'n';
	$newsitem_nw->datetime_pub_intern = !empty($_POST['datetime_pub_intern'])
		? $_POST['datetime_pub_intern']
		: null;

	// ── Publicatie extern ──────────────────────────────────────
	$newsitem_nw->pubind_extern = isset($_POST['pubind_extern']) ? 'j' : 'n';
	$newsitem_nw->datetime_pub_extern = !empty($_POST['datetime_pub_extern'])
		? $_POST['datetime_pub_extern']
		: null;

	// ── Afbeeldingen ───────────────────────────────────────────
	// Per afbeelding: bestand, breedte (%), positie (l/r) en de ruimte
	// erboven in regelhoogtes. Alles wordt hier begrensd, want wat uit een
	// formulier komt kan iemand ook met de hand veranderen.
	$pics = [];
	if (isset($_POST['pics']) && is_array($_POST['pics'])) {
		foreach ($_POST['pics'] as $pic) {
			if (!is_array($pic)) {
				continue;
			}
			$picfile = basename(trim((string)($pic['picfile'] ?? '')));   // alleen een bestandsnaam uit img/
			if ($picfile === '') {
				continue; // lege rijen overslaan
			}
			// Komma of punt mag ("1,5" of "1.5"); afronden op halve regels
			$marge = (float)str_replace(',', '.', (string)($pic['marge'] ?? '0'));
			$marge = round(max(0, min(10, $marge)) * 2) / 2;

			$pics[] = [
				'picfile' => $picfile,
				'width'   => max(10, min(100, (int)($pic['width'] ?? 50))),
				'positie' => in_array($pic['positie'] ?? '', ['l', 'r'], true)
							 ? $pic['positie']
							 : 'r',
				'marge'   => $marge,
			];
		}
	}
	$newsitem_nw->pics = $pics;

	// ── Opslaan ────────────────────────────────────────────────
	// In PHP 8 is null !== 0, dus === null voor een nieuw bericht.
	if ($newsitem_nw->id === null) {
		$newsitem_nw->saveToDB();
	} else {
		$newsitem_nw->updateToDB();
	}

	// Start de pagina opnieuw om een tweede update te voorkomen
	header('Location: mut_newsitem.php?id=' . (int)$newsitem_nw->id);
	exit();
}

if (isset($_POST['deleteNiBut']) && $_POST['deleteNiBut'] === 'delete') {
	if (isset($_SESSION['newsitem_id'])) {
		$newsitem         = new Newsitem('id', (int)$_SESSION['newsitem_id']);
		$newsitem->delind = 'j';
		$newsitem->updateToDB();
		header('Location: overz_newsitems.php');
		exit();
	}
}
