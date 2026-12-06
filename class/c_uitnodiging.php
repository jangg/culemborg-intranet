<?php
/* ------------------------------------------------------------------
 * Uitnodiging (dec 2026)
 *
 * Eén regel per genodigde per bijeenkomst (zie class Bijeenkomst), met
 * het antwoord ('' = nog niet gereageerd, 'j' = komt, 'n' = komt niet)
 * en een opmerking.
 *
 * Aan-/afmelden vanuit de mail zonder inloggen: elke mail bevat een
 * persoonlijke link met een token (net als "wachtwoord vergeten"). In
 * de database staat alleen de sha256-hash van die token. Een nieuwe mail
 * (bijv. een herinnering) maakt een nieuwe token; de links in de vorige
 * mail aan diezelfde persoon werken dan niet meer. De links werken tot
 * en met de dag van de bijeenkomst.
 *
 * Tabel: uitnodiging (migraties/2026-12-04_bijeenkomsten.sql)
 * ------------------------------------------------------------------ */
class Uitnodiging
{
	protected $id;
	protected $bijeenkomst_id;
	protected $user_id;
	protected $antwoord;
	protected $opmerking;
	protected $datetime_mail;
	protected $datetime_antwoord;
	// uit user/person (via JOIN), om te tonen en te mailen
	protected $voornaam;
	protected $tussenvoegsels;
	protected $achternaam;
	protected $emailadres;

	// Alle kolommen die de lees-functies ophalen; zo staan ze maar op één plek.
	const SELECT = "SELECT u.*, p.voornaam, p.tussenvoegsels, p.achternaam, p.emailadres
					FROM uitnodiging u
					JOIN user ON user.id = u.user_id
					JOIN person p ON p.person_id = user.id_person ";

	public function __construct (?array $row = NULL)
	{
		$this->id                = isset($row['id']) ? (int)$row['id'] : NULL;
		$this->bijeenkomst_id    = isset($row['bijeenkomst_id']) ? (int)$row['bijeenkomst_id'] : NULL;
		$this->user_id           = isset($row['user_id']) ? (int)$row['user_id'] : NULL;
		$this->antwoord          = $row['antwoord'] ?? '';
		$this->opmerking         = $row['opmerking'] ?? '';
		$this->datetime_mail     = $row['datetime_mail'] ?? NULL;
		$this->datetime_antwoord = $row['datetime_antwoord'] ?? NULL;
		$this->voornaam          = $row['voornaam'] ?? '';
		$this->tussenvoegsels    = $row['tussenvoegsels'] ?? '';
		$this->achternaam        = $row['achternaam'] ?? '';
		$this->emailadres        = $row['emailadres'] ?? '';
	}

	public function __get ($attr)
	{
		return $this->$attr;
	}

	public function naam (): string
	{
		// "Jan van Dijk": trim en preg_replace halen dubbele spaties weg als er geen tussenvoegsel is
		return trim(preg_replace('/\s+/', ' ', $this->voornaam . ' ' . $this->tussenvoegsels . ' ' . $this->achternaam));
	}

	public static function lijstVoor (int $bijeenkomstId): array
	{
		// Alle genodigden van een bijeenkomst, op voornaam. Geblokkeerde gebruikers niet.
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare(self::SELECT
				. "WHERE u.bijeenkomst_id = :b AND p.delind = 'n' ORDER BY p.voornaam, p.achternaam");
			$stmt->execute([':b' => $bijeenkomstId]);
			$rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (1) lijst mislukt: ' . $e->getMessage());
			return [];
		}
		return array_map(fn($row) => new Uitnodiging($row), $rows);
	}

	public static function vanGebruiker (int $bijeenkomstId, int $userId): ?Uitnodiging
	{
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare(self::SELECT . "WHERE u.bijeenkomst_id = :b AND u.user_id = :uid");
			$stmt->execute([':b' => $bijeenkomstId, ':uid' => $userId]);
			$row = $stmt->fetch(PDO::FETCH_ASSOC);
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (2) lezen mislukt: ' . $e->getMessage());
			return NULL;
		}
		return $row ? new Uitnodiging($row) : NULL;
	}

	public static function zoekOpToken (string $token): ?Uitnodiging
	{
		/* Voor rsvp.php. Alleen geldig zolang de bijeenkomst niet voorbij of
		   verwijderd is en de genodigde niet geblokkeerd. */
		if (!preg_match('/^[0-9a-f]{64}$/', $token))
			return NULL;
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare(self::SELECT
				. "JOIN bijeenkomst b ON b.id = u.bijeenkomst_id
				   WHERE u.token_hash = :hash AND b.delind = 'n' AND b.datum >= :vandaag AND p.delind = 'n'");
			$stmt->execute([':hash' => hash('sha256', $token), ':vandaag' => date('Y-m-d')]);
			$row = $stmt->fetch(PDO::FETCH_ASSOC);
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (3) token zoeken mislukt: ' . $e->getMessage());
			return NULL;
		}
		return $row ? new Uitnodiging($row) : NULL;
	}

	public static function zetGenodigden (int $bijeenkomstId, array $userIds): bool
	{
		/* Maakt de lijst genodigden gelijk aan $userIds:
		   - nieuwe genodigden krijgen een regel (INSERT IGNORE slaat over wie er al staat,
		     dankzij de UNIQUE KEY op bijeenkomst_id + user_id; hun antwoord blijft dus staan);
		   - wie niet meer in de lijst staat, wordt verwijderd (met zijn antwoord).
		   Een transactie zorgt dat het allemaal of helemaal niet gebeurt. */
		global $connection;
		$userIds = array_values(array_unique(array_map('intval', $userIds)));
		try
		{
			openDB();
			$connection->beginTransaction();
			if ($userIds)
			{
				// Zoveel vraagtekens als er ids zijn: "?,?,?"
				$vraagtekens = implode(',', array_fill(0, count($userIds), '?'));
				$stmt = $connection->prepare("DELETE FROM uitnodiging WHERE bijeenkomst_id = ? AND user_id NOT IN ($vraagtekens)");
				$stmt->execute(array_merge([$bijeenkomstId], $userIds));
				$stmt = $connection->prepare("INSERT IGNORE INTO uitnodiging (bijeenkomst_id, user_id) VALUES (?, ?)");
				foreach ($userIds as $uid)
					$stmt->execute([$bijeenkomstId, $uid]);
			}
			else
				$connection->prepare("DELETE FROM uitnodiging WHERE bijeenkomst_id = ?")->execute([$bijeenkomstId]);
			$connection->commit();
		}
		catch (PDOException $e)
		{
			if ($connection->inTransaction()) $connection->rollBack();
			error_log('Uitnodiging (4) genodigden opslaan mislukt: ' . $e->getMessage());
			return FALSE;
		}
		return TRUE;
	}

	public function maakToken (): ?string
	{
		// Nieuwe token voor de links in een mail; de vorige links van deze persoon vervallen.
		global $connection;
		$token = bin2hex(random_bytes(32));
		try
		{
			openDB();
			$stmt = $connection->prepare("UPDATE uitnodiging SET token_hash = :hash WHERE id = :id");
			$stmt->execute([':hash' => hash('sha256', $token), ':id' => $this->id]);
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (5) token opslaan mislukt: ' . $e->getMessage());
			return NULL;
		}
		return $token;
	}

	public function markeerGemaild (): void
	{
		global $connection;
		try
		{
			openDB();
			$stmt = $connection->prepare("UPDATE uitnodiging SET datetime_mail = :nu WHERE id = :id");
			$stmt->execute([':nu' => date('Y-m-d H:i:s'), ':id' => $this->id]);
			$this->datetime_mail = date('Y-m-d H:i:s');
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (6) markeren mislukt: ' . $e->getMessage());
		}
	}

	public function zetAntwoord (string $antwoord, string $opmerking): bool
	{
		// $antwoord: 'j' of 'n'. De opmerking wordt ingekort tot 500 tekens (de kolombreedte).
		if ($antwoord !== 'j' && $antwoord !== 'n')
			return FALSE;
		global $connection;
		$opmerking = mb_substr(trim($opmerking), 0, 500);
		try
		{
			openDB();
			$stmt = $connection->prepare("UPDATE uitnodiging SET antwoord = :a, opmerking = :o, datetime_antwoord = :nu WHERE id = :id");
			$stmt->execute([':a' => $antwoord, ':o' => $opmerking, ':nu' => date('Y-m-d H:i:s'), ':id' => $this->id]);
		}
		catch (PDOException $e)
		{
			error_log('Uitnodiging (7) antwoord opslaan mislukt: ' . $e->getMessage());
			return FALSE;
		}
		$this->antwoord  = $antwoord;
		$this->opmerking = $opmerking;
		return TRUE;
	}
}
