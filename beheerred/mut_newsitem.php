<?php
include_once "../config.php";
include_once "../class/c_user.php";
include_once "../class/c_newsitem.php";

/************************
Dit stukje is nodig om misbruik van de website voorkomen
*************************/
if (!isset($_SESSION["username"])) {
  header("location:../index.php");
  exit();
}
// Rechtencontrole (zie includes/rechten.php)
require_recht('redactie');
/**********************/

if (isset($_SESSION["userid"])) {
  $curr_user = new User("id", $_SESSION["userid"]);
} else {
  $curr_user = new User();
  $curr_user->id = "1";
}

if (isset($_GET["id"])) {
  $_SESSION["newsitem_id"] = (int)$_GET["id"];
  /* Haal de newsitem op */
  $newsitem = new Newsitem("id", $_SESSION["newsitem_id"]);
} else {
  $_SESSION["newsitem_id"] = "0";
  $newsitem = new Newsitem();
}

$user_created = new User("id", $newsitem->id_user_created);
 // Map met bestanden (pas eventueel aan)
 $directory = "../img/";

 // Alle bestanden ophalen (geen directories)
 $files = Tools::afbeeldingen($directory);   // alleen afbeeldingen (geen .htaccess e.d.)
?>

<!DOCTYPE html>
<html lang="nl-NL">
	<head>
	<?php include "../includes/head.php"; ?>
	<link href="../css/style2.css" rel="stylesheet" type="text/css">
	<link href="https://cdn.jsdelivr.net/npm/summernote@0.9.0/dist/summernote.min.css" rel="stylesheet">
	<script src="https://cdn.jsdelivr.net/npm/summernote@0.9.0/dist/summernote.min.js"></script>			
	<style>
		thead {
			text-align: left;
		}
		.pic-row td { vertical-align: middle; }
	</style>				
	</head>
	<body style="background-color: #dddddd;">
		
		<div class="container">
			<?php include "../includes/navbar.php"; ?>
		</div>
		<div class="container-fluid"  style="margin-top: 80px; background-color: #304280;">
			<div class="row header rounded text-white py-3">
				<h1 class="mx-auto">Nieuwsbericht</h1>
			</div>
		</div>
        <div class="container" style="padding-bottom: 10px;">
			<div class="row">
				<div class="col-12 bg-light mt-2 pt-2">
					<form method="POST" action="proces_newsitem.php" enctype="multipart/form-data" novalidate><?= csrf_veld() ?>
					<div class="row header rounded text-white p-1 m-1"  style="background-color: #304280;">
						<h4 class="mx-auto">nieuwsbericht gegevens</h1>
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Datum gemaakt</span>
						</div>
						<input id="datetime_created" type="text" name="datetime_created" class="form-control" value="<?php echo h($newsitem->datetime_created) ?>" disabled>
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						<span class="input-group-text" style="width: 100%;">Datum gewijzigd</span>
						</div>
						<input id="datetime_modified" type="text" name="datetime_modified" class="form-control" value="<?php echo h($newsitem->datetime_modified) ?>" disabled>
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						<span class="input-group-text" style="width: 100%;">Laatst gewijzigd door</span>
						</div>
						<input id="user_created" type="text" name="user_created" class="form-control" value="<?php echo h($user_created->username) ?>" disabled>
					</div>

					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Titel</span>
						</div>
						<input id="jg-titel" type="text" name="titel" class="form-control" value="<?php echo h($newsitem->titel) ?>">
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
							<span class=" input-group-text" style="width: 100%;">Subtitel</span>
						</div>
						<textarea type="text" name="subtitel" class="form-control" rows="3"><?php echo h($newsitem->subtitel) ?></textarea>
					</div>
					<div class="input-group input-group-sm mb-1" hidden>
						<div class="input-group-prepend" style="width: 100%;">
							<span class=" input-group-text" style="width: 100%;">Tekst</span>
						</div>
						<textarea style="width: 100%;" type="text" name="tekst" class="form-control summernote" rows="8"><?php // echo $newsitem->tekst; ?></textarea>
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 100%;">
							<span class=" input-group-text" style="width: 100%;">Tekst</span>
						</div>
						<textarea type="text" name="tekst_kort" class="form-control summernote" rows="14"><?php echo h($newsitem->tekst_kort) ?></textarea>
					</div>
					<div class="input-group input-group-sm mb-1" hidden>
						<div class="input-group-prepend" style="width: 100%;">
							<span class=" input-group-text" style="width: 100%;">Samenvatting</span>
						</div>
						<textarea type="text" name="tekst_samenvatting" class="form-control summernote" rows="5"><?php // echo $newsitem->tekst_samenvatting; ?></textarea>
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Button tekst</span>
						</div>
						<input id="tekst_knop" type="text" name="tekst_knop" class="form-control" value="<?php echo h($newsitem->tekst_knop) ?>">
					</div>
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Button link</span>
						</div>
						<input id="link_knop" type="text" name="link_knop" class="form-control" value="<?php echo h($newsitem->link_knop) ?>">
					</div>
					<div class="input-group input-group-sm mb-2">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text text-left text-wrap" style="width: 100%;">Intern publiceren</span>
						</div>
						<input type="checkbox" name="pubind_intern" class="form-control" value="j" style="margin-left: 15px;" 
						<?php if ($newsitem->pubind_intern == "j") {echo " checked";} ?>>	
					</div>
					
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Datum interne publicatie</span>
						</div>
						<input id="datetime_pub_intern" type="text" name="datetime_pub_intern" class="form-control" value="<?php echo h($newsitem->datetime_pub_intern) ?>">
					</div>
					<div class="input-group input-group-sm mb-2">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text text-left text-wrap" style="width: 100%;">Extern publiceren</span>
						</div>
						<input type="checkbox" name="pubind_extern" class="form-control" value="j" style="margin-left: 15px;" 
						<?php if ($newsitem->pubind_extern == "j") {echo " checked";} ?>>									
					</div>
					
					<div class="input-group input-group-sm mb-1">
						<div class="input-group-prepend" style="width: 30%;">
						  <span class="input-group-text" style="width: 100%;">Datum externe publicatie</span>
						</div>
						<input id="datetime_pub_extern" type="text" name="datetime_pub_extern" class="form-control" value="<?php echo h($newsitem->datetime_pub_extern) ?>">
					</div>
					<!-- ── Afbeeldingen (dec 2026, zoals smvintra) ─────── -->
					<div class="row header rounded text-white p-1 m-1 mt-3" style="background-color: #304280;">
						<h4 class="mx-auto">Afbeeldingen</h4>
					</div>
					<p class="small text-muted mb-1">
						De eerste afbeelding staat boven de tekst, de andere eronder.
						<b>Ruimte erboven</b> is de witruimte boven de afbeelding, in regels
						(0 = geen, 1 = één regel, 1,5 = anderhalve regel).
					</p>

					<table class="table table-sm table-bordered" id="pics-table">
						<thead class="thead-dark">
							<tr>
								<th style="width: 4%;">#</th>
								<th>Afbeelding</th>
								<th style="width: 12%;">Breedte (%)</th>
								<th style="width: 12%;">Positie</th>
								<th style="width: 14%;">Ruimte erboven (regels)</th>
								<th style="width: 6%;"></th>
							</tr>
						</thead>
						<tbody id="pics-tbody">
						<?php foreach ($newsitem->pics as $i => $pic): ?>
							<tr class="pic-row">
								<td class="pic-nr text-center"><?= $i + 1 ?></td>
								<td>
									<select name="pics[<?= $i ?>][picfile]"
											class="form-control form-control-sm">
										<option value="">--</option>
										<?php foreach ($files as $file): ?>
										<option value="<?= h($file) ?>"
											<?= $pic['picfile'] === $file ? 'selected' : '' ?>>
											<?= h($file) ?>
										</option>
										<?php endforeach; ?>
									</select>
								</td>
								<td>
									<input type="number"
										   name="pics[<?= $i ?>][width]"
										   class="form-control form-control-sm"
										   value="<?= (int)($pic['width'] ?? 50) ?>"
										   min="10" max="100">
								</td>
								<td>
									<select name="pics[<?= $i ?>][positie]"
											class="form-control form-control-sm">
										<option value="r" <?= ($pic['positie'] ?? 'r') === 'r' ? 'selected' : '' ?>>Rechts</option>
										<option value="l" <?= ($pic['positie'] ?? 'r') === 'l' ? 'selected' : '' ?>>Links</option>
									</select>
								</td>
								<td>
									<input type="number"
										   name="pics[<?= $i ?>][marge]"
										   class="form-control form-control-sm"
										   value="<?= h(rtrim(rtrim(number_format((float)($pic['marge'] ?? 0), 1, '.', ''), '0'), '.')) ?>"
										   min="0" max="10" step="0.5">
								</td>
								<td class="text-center">
									<button type="button"
											class="btn btn-danger btn-sm remove-pic-btn"
											title="Verwijder">&times;</button>
								</td>
							</tr>
						<?php endforeach; ?>
						</tbody>
					</table>

					<button type="button" id="add-pic-btn" class="btn btn-secondary btn-sm mb-3">
						<i class="fas fa-plus"></i> Afbeelding toevoegen
					</button>

					<div class="forms-group my-3">
						  <button name="saveNiBut" value="bewaar" type="submit" class="btn btn-primary btn-width btn-sm">Bewaar</button>
						  <button name="backNiBut" value="back" type="submit" class="btn btn-secondary btn-width btn-sm">Terug</button>
					  </div>
					</form>
				</div>
			</div>
		</div>
		<?php include "../includes/footer.php"; ?>
		<script>
			function jumpto(anchor){
				window.location.href = "#"+anchor;
			}
			$(document).ready(function() {
			  $('.summernote').summernote(
				  {
					height: 300,				 // set editor heigh
					width: 1200,
					minHeight: 200,			 // set minimum height of editor
					maxHeight: 600,			 // set maximum height of editor
					fontSize: '16px',
					fontSizes: ['8', '9', '10', '11', '12', '14', '16', '18', '24', '36'],
					lineHeights: ['0.6', '0.8', '1.0', '1.2', '1.4', '1.5', '2.0', '3.0'],
//					fontNames: ['Exo', 'Arial', 'Verdana', 'Georgia', 'Times New Roman', 'Courier New'],
					focus: true,				  // set focus to editable area after initializing summernote
					disableDragAndDrop: true,
					shortcuts: true,
					tabDisable: true,
					toolbar: [
						// [groupName, [list of button]]
						['style', ['bold', 'italic', 'underline', 'clear']],
						['style', ['style']],
//						['font', ['fontname', 'fontsize', 'strikethrough', 'superscript', 'subscript']],
//	 					['fontsize', ['fontsize']],
						['color', ['color']],
						['para', ['ul', 'ol', 'paragraph']],
						['height', ['height']],
						['table', ['table']],
						['insert', ['link']],
						['view', ['codeview', 'help']]					 
					],
					styleTags: [
						'p', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6'
					],
				  });

			$('.note-editable').css('font-size','16px');
			$("#datetime_pub_intern" ).datepicker(
			{
				dateFormat: "yy-mm-dd",
			});
			$("#datetime_pub_extern" ).datepicker(
				{
					dateFormat: "yy-mm-dd",
				});
		
			$('div.ui-datepicker').css({ fontSize: '0.8em' });
		});
		// ── Afbeeldingen beheer (dec 2026, zoals smvintra) ─────────

		// Bestandsnamen vanuit PHP meegeven als JSON-array
		const fileNames = <?= json_encode(array_values($files), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?>;

		/** Bouw de <option>-regels voor de keuzelijst met afbeeldingen */
		function buildOptions(selected = '') {
			let html = '<option value="">--</option>';
			fileNames.forEach(f => {
				const sel = f === selected ? ' selected' : '';
				const esc = f.replace(/&/g,'&amp;').replace(/"/g,'&quot;').replace(/</g,'&lt;');
				html += `<option value="${esc}"${sel}>${esc}</option>`;
			});
			return html;
		}

		/** Hernummer alle rijen en pas de name-attributen aan (pics[0], pics[1], ...) */
		function renumberRows() {
			document.querySelectorAll('#pics-tbody .pic-row').forEach((row, idx) => {
				row.querySelector('.pic-nr').textContent = idx + 1;
				row.querySelectorAll('[name]').forEach(el => {
					el.name = el.name.replace(/pics\[\d+\]/, `pics[${idx}]`);
				});
			});
		}

		/** Verwijder-knop koppelen */
		function attachRemove(btn) {
			btn.addEventListener('click', () => {
				btn.closest('.pic-row').remove();
				renumberRows();
			});
		}

		// Koppel aan bestaande rijen
		document.querySelectorAll('.remove-pic-btn').forEach(attachRemove);

		// Nieuwe rij toevoegen
		document.getElementById('add-pic-btn').addEventListener('click', () => {
			const tbody = document.getElementById('pics-tbody');
			const idx   = tbody.querySelectorAll('.pic-row').length;
			const tr    = document.createElement('tr');
			tr.className = 'pic-row';
			tr.innerHTML = `
				<td class="pic-nr text-center">${idx + 1}</td>
				<td>
					<select name="pics[${idx}][picfile]" class="form-control form-control-sm">
						${buildOptions()}
					</select>
				</td>
				<td>
					<input type="number" name="pics[${idx}][width]"
						   class="form-control form-control-sm"
						   value="50" min="10" max="100">
				</td>
				<td>
					<select name="pics[${idx}][positie]" class="form-control form-control-sm">
						<option value="r" selected>Rechts</option>
						<option value="l">Links</option>
					</select>
				</td>
				<td>
					<input type="number" name="pics[${idx}][marge]"
						   class="form-control form-control-sm"
						   value="1" min="0" max="10" step="0.5">
				</td>
				<td class="text-center">
					<button type="button" class="btn btn-danger btn-sm remove-pic-btn"
							title="Verwijder">&times;</button>
				</td>`;
			tbody.appendChild(tr);
			attachRemove(tr.querySelector('.remove-pic-btn'));
		});
		</script>

	</body>
</html>
