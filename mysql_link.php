<?php
require_once 'backend/mysql.php';
class mysql_link extends mysql{

	private const SCHEMA_VERSION = 4;

	public function __construct(){
		parent::__construct();
		$this->init_tables($this->user_table);
	}

	public function init_tables($users_table){
		$current_version = (int)$this->conn->query('PRAGMA user_version')->fetchColumn();
		if ($current_version >= self::SCHEMA_VERSION) {
			return;
		}
		$this->create_users_table($users_table);
		$this->create_remember_tokens_table($users_table);
		$this->create_link_table();
		$this->ensure_link_title_column();
		$this->ensure_link_public_column();
		$this->create_tag_table();
		$this->create_tag_rel_table();
		$this->deduplicate_tag_relationships();
		$this->create_indexes();
		$this->conn->exec('PRAGMA user_version = ' . self::SCHEMA_VERSION);
	}

	function create_link_table(){
		$this->db_query("CREATE TABLE IF NOT EXISTS $this->mysql_link_table (
			link_id INTEGER PRIMARY KEY AUTOINCREMENT,
			user_id INTEGER NOT NULL,
			url TEXT NOT NULL,
			description TEXT NOT NULL,
			imagelink TEXT NOT NULL,
			posttime TEXT,
			titulo TEXT NOT NULL DEFAULT '',
			is_public INTEGER NOT NULL DEFAULT 0,
			FOREIGN KEY (user_id) REFERENCES $this->user_table(user_id) ON DELETE CASCADE
		)");
	}
	private function ensure_link_title_column(){
		$columns = $this->db_query("PRAGMA table_info($this->mysql_link_table)")->fetchAll(PDO::FETCH_COLUMN, 1);
		if (!in_array('titulo', $columns, true)) {
			$this->db_query("ALTER TABLE $this->mysql_link_table ADD COLUMN titulo TEXT NOT NULL DEFAULT ''");
		}
	}
	private function ensure_link_public_column(){
		$columns = $this->db_query("PRAGMA table_info($this->mysql_link_table)")->fetchAll(PDO::FETCH_COLUMN, 1);
		if (!in_array('is_public', $columns, true)) {
			$this->db_query("ALTER TABLE $this->mysql_link_table ADD COLUMN is_public INTEGER NOT NULL DEFAULT 0");
		}
	}
	function create_tag_table(){
		$this->db_query("CREATE TABLE IF NOT EXISTS $this->mysql_tag_table (
			tag_id INTEGER PRIMARY KEY AUTOINCREMENT,
			tag TEXT NOT NULL UNIQUE,
			user_id INTEGER NOT NULL,
			posttime TEXT
		)");
	}
	function create_tag_rel_table(){
		$this->db_query("CREATE TABLE IF NOT EXISTS $this->mysql_link_tag_table (
			rel_id INTEGER PRIMARY KEY AUTOINCREMENT,
			link_id INTEGER NOT NULL,
			tag_id INTEGER NOT NULL,
			FOREIGN KEY (tag_id) REFERENCES $this->mysql_tag_table(tag_id) ON DELETE CASCADE,
			FOREIGN KEY (link_id) REFERENCES $this->mysql_link_table(link_id) ON DELETE CASCADE
		)");
	}
	private function deduplicate_tag_relationships(){
		$this->db_query("DELETE FROM $this->mysql_link_tag_table
			WHERE rel_id NOT IN (
				SELECT MIN(rel_id)
				FROM $this->mysql_link_tag_table
				GROUP BY link_id, tag_id
			)");
	}
	private function create_indexes(){
		$this->db_query("CREATE INDEX IF NOT EXISTS idx_links_user_link ON $this->mysql_link_table (user_id, link_id DESC)");
		$this->db_query("CREATE INDEX IF NOT EXISTS idx_links_public_link ON $this->mysql_link_table (is_public, link_id DESC)");
		$this->db_query("CREATE INDEX IF NOT EXISTS idx_rel_tag_link ON $this->mysql_link_tag_table (tag_id, link_id)");
		$this->db_query("CREATE UNIQUE INDEX IF NOT EXISTS idx_rel_link_tag_unique ON $this->mysql_link_tag_table (link_id, tag_id)");
	}
	private function normalize_tag($tag)
	{
		$tag = trim((string)$tag);
		if ($tag === '') {
			return '';
		}
		return function_exists('mb_strtolower') ? mb_strtolower($tag, 'UTF-8') : strtolower($tag);
	}
	private function get_tag_id($tag)
	{
		$stmt = $this->db_query("SELECT tag_id FROM $this->mysql_tag_table WHERE tag = ? LIMIT 1", array($tag));
		return (int)$stmt->fetchColumn();
	}

	public function add_link($url,$description,$imagelink,$titulo = '',$is_public = 0){
		$user_id = (int)$_SESSION['user_id'];
		$posttime = date("Y-m-d H:i:s");
		$is_public = $is_public ? 1 : 0;
		$this->db_query("INSERT INTO $this->mysql_link_table (user_id, url, description, imagelink, posttime, titulo, is_public) VALUES (?, ?, ?, ?, ?, ?, ?)", array($user_id, $url, $description, $imagelink, $posttime, $titulo, $is_public));
	}

	public function update_link($link_id, $user_id, $url, $description, $titulo, $is_public, $tags = array()){
		$link_id = (int)$link_id;
		$user_id = (int)$user_id;
		$is_public = $is_public ? 1 : 0;
		$this->conn->beginTransaction();
		$exists = $this->db_query(
			"SELECT 1 FROM $this->mysql_link_table WHERE link_id = ? AND user_id = ? LIMIT 1",
			array($link_id, $user_id)
		)->fetchColumn();
		if ($exists === false) {
			$this->conn->rollBack();
			return false;
		}
		$old_tag_ids = $this->db_query(
			"SELECT tag_id FROM $this->mysql_link_tag_table WHERE link_id = ?",
			array($link_id)
		)->fetchAll(PDO::FETCH_COLUMN);
		$this->db_query(
			"UPDATE $this->mysql_link_table SET url = ?, description = ?, titulo = ?, is_public = ? WHERE link_id = ? AND user_id = ?",
			array($url, $description, $titulo, $is_public, $link_id, $user_id)
		);
		$this->db_query(
			"DELETE FROM $this->mysql_link_tag_table WHERE link_id = ?",
			array($link_id)
		);
		foreach ($tags as $tag) {
			$this->add_tag($tag, $link_id);
		}
		foreach ($old_tag_ids as $tag_id) {
			$this->db_query("DELETE FROM $this->mysql_tag_table
				WHERE tag_id = ? AND NOT EXISTS (
					SELECT 1 FROM $this->mysql_link_tag_table WHERE tag_id = ?
				)", array((int)$tag_id, (int)$tag_id));
		}
		$this->conn->commit();
		return true;
	}

	public function get_tag_by_id($tag_id)
	{
		$stmt = $this->db_query("SELECT tag_id, tag FROM $this->mysql_tag_table WHERE tag_id = ? LIMIT 1", array((int)$tag_id));
		$row = $stmt->fetch();
		return $row ?: null;
	}

	public function add_tag($tag,$link_id){
		$tag = $this->normalize_tag($tag);
		if ($tag === '') {
			return;
		}
		$user_id = (int)$_SESSION['user_id'];
		$posttime = date("Y-m-d H:i:s");

		$this->db_query("INSERT OR IGNORE INTO $this->mysql_tag_table (tag, user_id, posttime) VALUES (?, ?, ?)", array($tag, $user_id, $posttime));
		$tag_id = $this->get_tag_id($tag);
		if ($tag_id <= 0) {
			return;
		}

		$link_id = (int)$link_id;
		$this->db_query("INSERT OR IGNORE INTO $this->mysql_link_tag_table (link_id, tag_id) VALUES (?, ?)", array($link_id, $tag_id));
	}

	public function delete_link($link_id, $user_id){
		$this->conn->beginTransaction();
		$tag_ids = $this->db_query(
			"SELECT tag_id FROM $this->mysql_link_tag_table WHERE link_id = ?",
			array((int)$link_id)
		)->fetchAll(PDO::FETCH_COLUMN);
		$deleted = $this->db_query(
			"DELETE FROM $this->mysql_link_table WHERE link_id = ? AND user_id = ?",
			array((int)$link_id, (int)$user_id)
		)->rowCount();
		if ($deleted !== 1) {
			$this->conn->rollBack();
			return false;
		}
		foreach ($tag_ids as $tag_id) {
			$this->db_query("DELETE FROM $this->mysql_tag_table
				WHERE tag_id = ? AND NOT EXISTS (
					SELECT 1 FROM $this->mysql_link_tag_table WHERE tag_id = ?
				)", array((int)$tag_id, (int)$tag_id));
		}
		$this->conn->commit();
		return true;
	}

	private function get_tags_for_links($link_ids)
	{
		if (empty($link_ids)) {
			return array();
		}
		$placeholders = implode(',', array_fill(0, count($link_ids), '?'));
		$stmt = $this->db_query(
			"SELECT r.link_id, t.tag_id, t.tag
			FROM $this->mysql_link_tag_table r
			INNER JOIN $this->mysql_tag_table t ON t.tag_id = r.tag_id
			WHERE r.link_id IN ($placeholders)
			ORDER BY t.tag ASC",
			$link_ids
		);
		$tags_by_link = array();
		while ($row = $stmt->fetch()) {
			$lid = (int)$row['link_id'];
			$tag = new stdClass();
			$tag->id = (int)$row['tag_id'];
			$tag->name = (string)$row['tag'];
			$tags_by_link[$lid][] = $tag;
		}
		return $tags_by_link;
	}
	private function append_search_condition(&$conditions, &$params, $search)
	{
		$search = trim((string)$search);
		if ($search === '') {
			return;
		}
		$escaped = str_replace(array('\\', '%', '_'), array('\\\\', '\\%', '\\_'), $search);
		$like = '%' . $escaped . '%';
		$conditions[] = "(titulo LIKE ? ESCAPE '\\' OR url LIKE ? ESCAPE '\\' OR description LIKE ? ESCAPE '\\')";
		$params[] = $like;
		$params[] = $like;
		$params[] = $like;
	}

	public function get_all_public_links($begin,$limit,$tag,$search = '')
	{
		$begin = max(0, (int)$begin);
		$limit = min(50, max(1, (int)$limit));
		$tag = is_null($tag) ? null : (int)$tag;
		$conditions = array('is_public = 1');
		$params = array();
		if (!is_null($tag)) {
			$conditions[] = "link_id IN (SELECT link_id FROM $this->mysql_link_tag_table WHERE tag_id = ?)";
			$params[] = $tag;
		}
		$this->append_search_condition($conditions, $params, $search);
		$where = 'WHERE ' . implode(' AND ', $conditions);
		return $this->fetch_links($where, $params, $begin, $limit);
	}

	public function get_all_personal_links($begin,$limit,$tag,$search = '')
	{
		$begin = max(0, (int)$begin);
		$limit = min(50, max(1, (int)$limit));
		$tag = is_null($tag) ? null : (int)$tag;
		$user_id = (int)$_SESSION['user_id'];
		$conditions = array('user_id = ?');
		$params = array($user_id);
		if (!is_null($tag)) {
			$conditions[] = "link_id IN (SELECT link_id FROM $this->mysql_link_tag_table WHERE tag_id = ?)";
			$params[] = $tag;
		}
		$this->append_search_condition($conditions, $params, $search);
		$where = 'WHERE ' . implode(' AND ', $conditions);
		return $this->fetch_links($where, $params, $begin, $limit);
	}

	private function fetch_links($where, $parameters, $begin, $limit)
	{
		$obj = new stdClass();
		$obj->start_offset = $begin;
		$obj->end_offset = $begin + $limit;
		$count = $this->db_query("SELECT COUNT(*) FROM $this->mysql_link_table $where", $parameters);
		$obj->total_count = (int)$count->fetchColumn();
		$raw = $this->db_query("SELECT * FROM $this->mysql_link_table $where ORDER BY link_id DESC LIMIT ? OFFSET ?", array_merge($parameters, array($limit, $begin)));
		$obj->links = $raw->fetchAll();
		$link_ids = array_map(function($link) {
			return (int)$link['link_id'];
		}, $obj->links);
		$tags_by_link = $this->get_tags_for_links($link_ids);
		$obj->tags = array();
		foreach ($obj->links as $link) {
			$lid = (int)$link['link_id'];
			$obj->tags[] = $tags_by_link[$lid] ?? array();
		}
		return $obj;
	}

	public function get_tags($user_id = null)
	{
		if ($user_id !== null) {
			$raw = $this->db_query(
				"SELECT t.tag_id, t.tag, COUNT(DISTINCT r.link_id) AS link_count
				FROM $this->mysql_tag_table t
				INNER JOIN $this->mysql_link_tag_table r ON r.tag_id = t.tag_id
				INNER JOIN $this->mysql_link_table l ON l.link_id = r.link_id
				WHERE l.user_id = ?
				GROUP BY t.tag_id, t.tag
				ORDER BY link_count DESC, t.tag ASC",
				array((int)$user_id)
			);
			return $raw->fetchAll();
		}
		$raw = $this->db_query(
			"SELECT t.tag_id, t.tag, COUNT(DISTINCT r.link_id) AS link_count
			FROM $this->mysql_tag_table t
			INNER JOIN $this->mysql_link_tag_table r ON r.tag_id = t.tag_id
			INNER JOIN $this->mysql_link_table l ON l.link_id = r.link_id
			WHERE l.is_public = 1
			GROUP BY t.tag_id, t.tag
			ORDER BY link_count DESC, t.tag ASC"
		);
		return $raw->fetchAll();
	}
}
?>