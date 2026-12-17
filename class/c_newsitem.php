<?php
/**
 * Newsitem — een nieuwsbericht (tabel newsitem) met zijn afbeeldingen
 * (tabel newsitem_pic).
 *
 * Dec 2026: afbeeldingen overgenomen van smvintra. Vroeger waren er vier
 * vaste kolommen picfile1..picfile4; nu heeft een bericht een lijst
 * afbeeldingen ($pics), elk met:
 *   picfile  bestandsnaam in img/
 *   width    breedte in procenten (10-100)
 *   positie  'l' = links, 'r' = rechts
 *   marge    ruimte boven de afbeelding, in regelhoogtes (0-10, stappen van 0,5)
 *
 * De oude kolommen picfile1..4 blijven (voorlopig) in de tabel staan, maar
 * worden niet meer gelezen of geschreven. Voor code die nog $newsitem->picfile1
 * gebruikt (pub-jhmz/nieuwsbericht.php) geeft __get() de bestandsnaam van
 * afbeelding 1..4 uit $pics terug.
 *
 * Deze class staat ook in pub-jhmz/class/ en moet daar identiek zijn.
 */
class Newsitem
{
	protected ?int    $id;
	protected string  $delind;
	protected ?int    $id_user_created;
	protected ?string $datetime_created;
	protected ?string $datetime_modified;
	protected ?string $titel;
	protected ?string $subtitel;
	protected ?string $tekst;
	protected ?string $tekst_kort;
	protected ?string $tekst_samenvatting;
	protected ?string $tekst_knop;
	protected ?string $link_knop;
	protected string  $pubind_intern;
	protected ?string $datetime_pub_intern;
	protected string  $pubind_extern;
	protected ?string $datetime_pub_extern;
	protected array   $pics; // [['picfile'=>'...','width'=>50,'positie'=>'r','marge'=>1.0], ...]

	public function __construct()
	{
		$this->id                  = null;
		$this->delind              = 'n';
		$this->id_user_created     = null;
		$this->datetime_created    = null;
		$this->datetime_modified   = null;
		$this->titel               = '';
		$this->subtitel            = '';
		$this->tekst               = '';
		$this->tekst_kort          = '';
		$this->tekst_samenvatting  = '';
		$this->tekst_knop          = '';
		$this->link_knop           = '';
		$this->pubind_intern       = 'n';
		$this->datetime_pub_intern = null;
		$this->pubind_extern       = 'n';
		$this->datetime_pub_extern = null;
		$this->pics                = [];

		$a = func_get_args();
		$i = func_num_args();
		if (method_exists($this, $f = '__construct' . $i)) {
			call_user_func_array([$this, $f], $a);
		}
	}

	protected function __construct2(string $attr, mixed $value): void
	{
		if ($attr === 'id') {
			$this->__construct1($this->readNewsitemWithId((int)$value));
		}
	}

	protected function __construct1(array|false $row): void
	{
		if (empty($row)) {
			$this->id = null;
			return;
		}
		$this->id                  = (int)$row['id'];
		$this->delind              = $row['delind']              ?? 'n';
		$this->id_user_created     = isset($row['id_user_created']) ? (int)$row['id_user_created'] : null;
		$this->datetime_created    = $row['datetime_created']    ?? null;
		$this->datetime_modified   = $row['datetime_modified']   ?? null;
		$this->titel               = $row['titel']               ?? '';
		$this->subtitel            = $row['subtitel']            ?? '';
		$this->tekst               = $row['tekst']               ?? '';
		$this->tekst_kort          = $row['tekst_kort']          ?? '';
		$this->tekst_samenvatting  = $row['tekst_samenvatting']  ?? '';
		$this->tekst_knop          = $row['tekst_knop']          ?? '';
		$this->link_knop           = $row['link_knop']           ?? '';
		$this->pubind_intern       = $row['pubind_intern']       ?? 'n';
		$this->datetime_pub_intern = $row['datetime_pub_intern'] ?? null;
		$this->pubind_extern       = $row['pubind_extern']       ?? 'n';
		$this->datetime_pub_extern = $row['datetime_pub_extern'] ?? null;
		$this->pics                = $this->readPicsForNewsitem($this->id);
	}

	public function __destruct() {}

	public function __get(string $attr): mixed
	{
		// Oude namen picfile1..picfile4: bestandsnaam van afbeelding 1..4
		if (preg_match('/^picfile([1-4])$/', $attr, $m)) {
			return $this->pics[(int)$m[1] - 1]['picfile'] ?? '';
		}
		return $this->$attr;
	}

	public function __set(string $attr, mixed $value): void
	{
		$this->$attr = $value;
	}

	public function __toString(): string
	{
		return sprintf(
			'id=%s | titel=%s | datetime_pub_intern=%s | afbeeldingen=%d',
			$this->id ?? 'NULL',
			$this->titel,
			$this->datetime_pub_intern ?? 'NULL',
			count($this->pics)
		);
	}

	// ----------------------------------------------------------
	// Lees-methoden
	// ----------------------------------------------------------

	protected function readNewsitemWithId(int $id): array|false
	{
		global $connection;
		try {
			openDB();
			$stmt = $connection->prepare(
				"SELECT * FROM newsitem WHERE id = :id AND delind = 'n' LIMIT 1;"
			);
			$stmt->bindValue(':id', $id, PDO::PARAM_INT);
			$stmt->execute();
			return $stmt->fetch(PDO::FETCH_ASSOC);
		} catch (PDOException $e) {
			error_log('Newsitem readNewsitemWithId: ' . $e->getMessage());
			return false;
		}
	}

	protected function readPicsForNewsitem(int $newsitem_id): array
	{
		global $connection;
		try {
			openDB();
			$stmt = $connection->prepare(
				"SELECT * FROM newsitem_pic
				  WHERE newsitem_id = :newsitem_id
				  ORDER BY volgorde ASC;"
			);
			$stmt->bindValue(':newsitem_id', $newsitem_id, PDO::PARAM_INT);
			$stmt->execute();
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
			// marge komt als tekst ("1.5") uit MySQL: maak er een getal van
			foreach ($rows as &$row) {
				$row['width'] = (int)$row['width'];
				$row['marge'] = (float)($row['marge'] ?? 0);
			}
			unset($row);
			return $rows;
		} catch (PDOException $e) {
			error_log('Newsitem readPicsForNewsitem: ' . $e->getMessage());
			return [];
		}
	}

	// ----------------------------------------------------------
	// Opslaan / bijwerken
	// ----------------------------------------------------------

	private function bindCommonValues(\PDOStatement $stmt): void
	{
		$stmt->bindValue(':delind',             $this->delind,             PDO::PARAM_STR);
		$stmt->bindValue(':id_user_created',    $this->id_user_created,    PDO::PARAM_INT);
		$stmt->bindValue(':datetime_created',   $this->datetime_created,   PDO::PARAM_STR);
		$stmt->bindValue(':datetime_modified',  $this->datetime_modified,  PDO::PARAM_STR);
		$stmt->bindValue(':titel',              $this->titel,              PDO::PARAM_STR);
		$stmt->bindValue(':subtitel',           $this->subtitel,           PDO::PARAM_STR);
		$stmt->bindValue(':tekst',              $this->tekst,              PDO::PARAM_STR);
		$stmt->bindValue(':tekst_kort',         $this->tekst_kort,         PDO::PARAM_STR);
		$stmt->bindValue(':tekst_samenvatting', $this->tekst_samenvatting, PDO::PARAM_STR);
		$stmt->bindValue(':tekst_knop',         $this->tekst_knop,         PDO::PARAM_STR);
		$stmt->bindValue(':link_knop',          $this->link_knop,          PDO::PARAM_STR);
		$stmt->bindValue(':pubind_intern',      $this->pubind_intern,      PDO::PARAM_STR);

		if (!empty($this->datetime_pub_intern)) {
			$stmt->bindValue(':datetime_pub_intern', $this->datetime_pub_intern, PDO::PARAM_STR);
		} else {
			$stmt->bindValue(':datetime_pub_intern', null, PDO::PARAM_NULL);
		}

		$stmt->bindValue(':pubind_extern', $this->pubind_extern, PDO::PARAM_STR);

		if (!empty($this->datetime_pub_extern)) {
			$stmt->bindValue(':datetime_pub_extern', $this->datetime_pub_extern, PDO::PARAM_STR);
		} else {
			$stmt->bindValue(':datetime_pub_extern', null, PDO::PARAM_NULL);
		}
	}

	private function savePicsToDB(): void
	{
		global $connection;

		// Verwijder alle bestaande pics voor dit newsitem
		$stmt = $connection->prepare(
			"DELETE FROM newsitem_pic WHERE newsitem_id = :newsitem_id"
		);
		$stmt->bindValue(':newsitem_id', $this->id, PDO::PARAM_INT);
		$stmt->execute();

		if (empty($this->pics)) {
			return;
		}

		// Voeg alle nieuwe pics in
		$stmt = $connection->prepare(
			"INSERT INTO newsitem_pic (newsitem_id, volgorde, picfile, width, positie, marge)
			 VALUES (:newsitem_id, :volgorde, :picfile, :width, :positie, :marge)"
		);

		$volgorde = 1;
		foreach ($this->pics as $pic) {
			if (empty($pic['picfile'])) {
				continue;
			}
			$stmt->bindValue(':newsitem_id', $this->id,                    PDO::PARAM_INT);
			$stmt->bindValue(':volgorde',    $volgorde,                    PDO::PARAM_INT);
			$stmt->bindValue(':picfile',     $pic['picfile'],              PDO::PARAM_STR);
			$stmt->bindValue(':width',       (int)($pic['width'] ?? 50),   PDO::PARAM_INT);
			$stmt->bindValue(':positie',     $pic['positie'] ?? 'r',       PDO::PARAM_STR);
			// DECIMAL-kolom: als tekst met een punt doorgeven ("1.5")
			$stmt->bindValue(':marge',       number_format((float)($pic['marge'] ?? 0), 1, '.', ''), PDO::PARAM_STR);
			$stmt->execute();
			$volgorde++;
		}
	}

	public function saveToDB(): bool
	{
		global $connection;
		try {
			openDB();
			$sql = "INSERT INTO newsitem
						(delind, id_user_created, datetime_created, datetime_modified,
						 titel, subtitel, tekst, tekst_kort, tekst_samenvatting,
						 tekst_knop, link_knop, pubind_intern, datetime_pub_intern,
						 pubind_extern, datetime_pub_extern)
					VALUES
						(:delind, :id_user_created, :datetime_created, :datetime_modified,
						 :titel, :subtitel, :tekst, :tekst_kort, :tekst_samenvatting,
						 :tekst_knop, :link_knop, :pubind_intern, :datetime_pub_intern,
						 :pubind_extern, :datetime_pub_extern)";

			$stmt = $connection->prepare($sql);
			$this->bindCommonValues($stmt);
			$stmt->execute();
			$this->id = (int)$connection->lastInsertId();
			$this->savePicsToDB();
		} catch (PDOException $e) {
			error_log('Newsitem saveToDB: ' . $e->getMessage());
			return false;
		}
		return true;
	}

	public function updateToDB(): bool
	{
		global $connection;
		try {
			openDB();
			$sql = "UPDATE newsitem SET
						delind              = :delind,
						id_user_created     = :id_user_created,
						datetime_created    = :datetime_created,
						datetime_modified   = :datetime_modified,
						titel               = :titel,
						subtitel            = :subtitel,
						tekst               = :tekst,
						tekst_kort          = :tekst_kort,
						tekst_samenvatting  = :tekst_samenvatting,
						tekst_knop          = :tekst_knop,
						link_knop           = :link_knop,
						pubind_intern       = :pubind_intern,
						datetime_pub_intern = :datetime_pub_intern,
						pubind_extern       = :pubind_extern,
						datetime_pub_extern = :datetime_pub_extern
					WHERE id = :id;";

			$stmt = $connection->prepare($sql);
			$stmt->bindValue(':id', $this->id, PDO::PARAM_INT);
			$this->bindCommonValues($stmt);
			$stmt->execute();
			$this->savePicsToDB();
		} catch (PDOException $e) {
			error_log('Newsitem updateToDB: ' . $e->getMessage());
			return false;
		}
		return true;
	}
}
