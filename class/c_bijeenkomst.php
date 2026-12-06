<?php
/* ------------------------------------------------------------------
 * Bijeenkomst (dec 2026)
 *
 * Een bijeenkomst waarvoor maatjes worden uitgenodigd: een maatjesavond,
 * een training, een borrel, ... Er kunnen meerdere tegelijk lopen.
 * Wie is uitgenodigd en wat diegene heeft geantwoord, staat in de class
 * Uitnodiging (tabel uitnodiging).
 *
 * Tabel: bijeenkomst (migraties/2026-12-04_bijeenkomsten.sql)
 * Pagina's: bijeenkomsten.php (overzicht), bijeenkomst.php (aanmeldlijst),
 *           bijeenkomst_beheer.php (maken, genodigden, mail versturen),
 *           rsvp.php (aan-/afmelden vanuit de mail, zonder inloggen).
 *
 * De tekst is gewone tekst (geen HTML); een witregel begint een nieuwe
 * alinea. Toon hem altijd met alineasHtml(), die ook h() doet.
 * ------------------------------------------------------------------ */
class Bijeenkomst
{
	protected $id;
	protected $titel;
	protected $datum;			// 'JJJJ-MM-DD'
	protected $begintijd;		// 'UU:MM:SS' of NULL
	protected $eindtijd;		// 'UU:MM:SS' of NULL
	protected $locatie;
	protected $tekst;
	protected $delind;
	// alleen gevuld door lijst(): aantallen uit de tabel uitnodiging
	protected $aantalJa = 0;
	protected $aantalNee = 0;
	protected $aantalOpen = 0;
	protected $mijnAntwoord = NULL;	// NULL = niet uitgenodigd, '' = nog niet gereageerd, 'j' of 'n'

	public function __construct (?array $row = NULL)
	{
		$this->id        = isset($row['id']) ? (int)$row['id'] : NULL;
		$this->titel     = $row['titel']     ?? '';
		$this->datum     = $row['datum']     ?? '';
		$this->begintijd = $row['begintijd'] ?? NULL;
		$this->eindtijd  = $row['eindtijd']  ?? NULL;
		$this->locatie   = $row['locatie']   ?? '';
		$this->tekst     = $row['tekst']     ?? '';
		$this->delind    = $row['delind']    ?? 'n';
		$this->aantalJa     = (int)($row['aantal_ja']   ?? 0);
		$this->aantalNee    = (int)($row['aantal_nee']  ?? 0);
		$this->aantalOpen   = (int)($row['aantal_open'] ?? 0);
		$this->mijnAntwoord = $row['mijn_antwoord'] ?? NULL;
	}

	public function __get ($attr)
	{
		return $this->$attr;
	}

	public function __set ($attr, $value)
	{
		$this->$attr = $value;
	}

	public static function lees (int $id): ?Bijeenkomst
	{
		// Eén bijeenkomst, of NULL als hij niet bestaat of verwijderd is.
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare("SELECT * FROM bijeenkomst WHERE id = :id AND delind = 'n'");
			$stmt->execute([':id' => $id]);
			$row = $stmt->fetch(PDO::FETCH_ASSOC);
		}
		catch (PDOException $e)
		{
			error_log('Bijeenkomst (1) lezen mislukt: ' . $e->getMessage());
			return NULL;
		}
		return $row ? new Bijeenkomst($row) : NULL;
	}

	public static function lijst (bool $voorbij, int $userId): array
	{
		/* Komende bijeenkomsten (vanaf vandaag, vroegste eerst), of de voorbije
		   (laatste eerst). Met per bijeenkomst de aantallen ja/nee/nog niet en
		   het antwoord van gebruiker $userId. Die aantallen komen uit
		   subquery's: een SELECT binnen de SELECT, per regel uitgevoerd. */
		global $connection;
		try
		{
			openDB();
			$sql = "SELECT b.*,
						(SELECT COUNT(*) FROM uitnodiging u WHERE u.bijeenkomst_id = b.id AND u.antwoord = 'j') AS aantal_ja,
						(SELECT COUNT(*) FROM uitnodiging u WHERE u.bijeenkomst_id = b.id AND u.antwoord = 'n') AS aantal_nee,
						(SELECT COUNT(*) FROM uitnodiging u WHERE u.bijeenkomst_id = b.id AND u.antwoord = '')  AS aantal_open,
						(SELECT u.antwoord FROM uitnodiging u WHERE u.bijeenkomst_id = b.id AND u.user_id = :uid) AS mijn_antwoord
					FROM bijeenkomst b
					WHERE b.delind = 'n' AND b.datum " . ($voorbij ? "<" : ">=") . " :vandaag
					ORDER BY b.datum " . ($voorbij ? "DESC" : "ASC") . ", b.begintijd";
			$stmt = $connection->prepare($sql);
			$stmt->execute([':uid' => $userId, ':vandaag' => date('Y-m-d')]);
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
		}
		catch (PDOException $e)
		{
			error_log('Bijeenkomst (2) lijst mislukt: ' . $e->getMessage());
			return [];
		}
		return array_map(fn($row) => new Bijeenkomst($row), $rows);
	}

	public function opslaan (int $userId): bool
	{
		// Nieuw (id = NULL): toevoegen en id invullen. Anders: bijwerken.
		global $connection;
		$nu = date('Y-m-d H:i:s');
		$waarden = [
			':titel'     => $this->titel,
			':datum'     => $this->datum,
			':begintijd' => $this->begintijd ?: NULL,	// leeg = geen tijd
			':eindtijd'  => $this->eindtijd ?: NULL,
			':locatie'   => $this->locatie,
			':tekst'     => $this->tekst,
			':nu'        => $nu,
		];
		try
		{
			openDB();
			if ($this->id === NULL)
			{
				$stmt = $connection->prepare("INSERT INTO bijeenkomst
							(titel, datum, begintijd, eindtijd, locatie, tekst, delind, id_user_created, datetime_created, datetime_modified)
						VALUES (:titel, :datum, :begintijd, :eindtijd, :locatie, :tekst, 'n', :uid, :nu, :nu)");
				$stmt->execute($waarden + [':uid' => $userId]);
				$this->id = (int)$connection->lastInsertId();
			}
			else
			{
				$stmt = $connection->prepare("UPDATE bijeenkomst SET titel = :titel, datum = :datum, begintijd = :begintijd,
							eindtijd = :eindtijd, locatie = :locatie, tekst = :tekst, datetime_modified = :nu
						WHERE id = :id");
				$stmt->execute($waarden + [':id' => $this->id]);
			}
		}
		catch (PDOException $e)
		{
			error_log('Bijeenkomst (3) opslaan mislukt: ' . $e->getMessage());
			return FALSE;
		}
		return TRUE;
	}

	public function verwijder (): bool
	{
		// Niet echt weg: delind = 'j'. De uitnodigingen blijven bewaard, maar de links in de mails werken niet meer.
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare("UPDATE bijeenkomst SET delind = 'j', datetime_modified = :nu WHERE id = :id");
			$stmt->execute([':nu' => date('Y-m-d H:i:s'), ':id' => $this->id]);
		}
		catch (PDOException $e)
		{
			error_log('Bijeenkomst (4) verwijderen mislukt: ' . $e->getMessage());
			return FALSE;
		}
		return TRUE;
	}

	public function isVoorbij (): bool
	{
		return $this->datum < date('Y-m-d');
	}

	public function datumTekst (): string
	{
		// bijvoorbeeld "vrijdag 12 december 2026". Geen geldige datum (bijv. na een tikfout
		// in het formulier)? Dan de datum zoals hij is, in plaats van een foutmelding.
		$d = DateTimeImmutable::createFromFormat('!Y-m-d', (string)$this->datum);
		if (!$d || $d->format('Y-m-d') !== $this->datum)
			return (string)$this->datum;
		return Tools::nlWeekdag($d) . ' ' . Tools::nlDatumLang($d);
	}

	public function tijdTekst (): string
	{
		// bijvoorbeeld "19:30 - 22:00 uur", "19:30 uur" of ''
		if (empty($this->begintijd))
			return '';
		$t = substr($this->begintijd, 0, 5);
		if (!empty($this->eindtijd))
			$t .= ' - ' . substr($this->eindtijd, 0, 5);
		return $t . ' uur';
	}

	public function wanneerTekst (): string
	{
		// "vrijdag 12 december 2026, 19:30 - 22:00 uur"
		$tijd = $this->tijdTekst();
		return $this->datumTekst() . ($tijd !== '' ? ', ' . $tijd : '');
	}

	public static function alineasHtml (string $tekst): string
	{
		// Gewone tekst naar HTML: een witregel = nieuwe alinea, een enter = <br/>.
		// h() maakt elke alinea veilig, dus HTML in de tekst doet niets.
		$html = '';
		foreach (preg_split('/\R\s*\R/', trim($tekst)) as $alinea)
			if (trim($alinea) !== '')
				$html .= '<p>' . nl2br(h(trim($alinea))) . '</p>';
		return $html;
	}
}
