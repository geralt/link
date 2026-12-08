<?php
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: strict-origin-when-cross-origin');
require_once 'mysql_link.php';
require_once 'backend/login.php';

function html_value($value)
{
	return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

function truncate_text($value, $max_length)
{
	$text = trim((string)$value);
	if (function_exists('mb_substr')) {
		return mb_substr($text, 0, $max_length, 'UTF-8');
	}
	return substr($text, 0, $max_length);
}

function safe_link_url($url)
{
	$parts = parse_url($url);
	if (!$parts || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)) {
		return '#';
	}
	return html_value($url);
}

function logout_button()
{
	return '<div>
		<div id="user_id" class="invisible">'.html_value($_SESSION['user_id']).'</div>
		<div id="user_name">'.html_value($_SESSION['user']).'</div>
		<input type="hidden" id="csrf_token" value="'.html_value(csrf_token()).'">
		<button onclick="logout()">logout</button>
	</div>';
}

function new_link_page()
{
	return '<div id="container_new_link">
		<form name="new_link_form" id="new_link_form" onsubmit="process_new_link(event); return false;">
			<input type="hidden" name="csrf_token" value="'.html_value(csrf_token()).'">
			<input name="new_title" type="text" id="new_title" placeholder="title" maxlength="200" required>
			<input name="new_link" type="url" id="new_link" placeholder="https://" class="new_link_input" required>
			<textarea name="new_desc" id="new_desc" placeholder="description" class="new_desc_input"></textarea>
			<input name="new_tags" type="text" id="new_tags" placeholder="tag1, tag2" class="new_tags_input">
			<div class="form_footer_row">
				<label class="visibility_toggle"><input name="is_public" type="checkbox" id="new_is_public" value="1"> Make public</label>
				<button type="submit">Submit</button>
			</div>
		</form>
	</div>';
}

function link_html($link_data, $tag_data=array(), $can_manage=false)
{
	$stags = '';
	$tag_names = array();
	foreach ($tag_data as $tag) {
		$tag_names[] = $tag->name;
		$stags .= '<div class="link_tag" onclick="load_tagid_page('.(int)$tag->id.')">'.html_value($tag->name).'</div>';
	}
	$safe_url = safe_link_url($link_data['url']);
	$raw_title = trim((string)($link_data['titulo'] ?? ''));
	$title = $raw_title !== '' ? $raw_title : $link_data['url'];
	$is_public = !empty($link_data['is_public']) ? 1 : 0;
	$visibility_badge = $can_manage
		? '<span class="link_visibility '.($is_public ? 'is_public' : 'is_private').'">'.($is_public ? 'Public' : 'Private').'</span>'
		: '';
	$actions = $can_manage
		? '<div class="link_card_actions">'.$visibility_badge.'<button type="button" class="link_edit_button" title="Edit link" aria-label="Edit link" onclick="open_edit_link('.(int)$link_data['link_id'].')">Edit</button><button type="button" class="link_delete_button" title="Delete link" aria-label="Delete link" onclick="delete_link('.(int)$link_data['link_id'].')">&times;</button></div>'
		: '';
	return '<div class="container_link" data-link-id="'.(int)$link_data['link_id'].'" data-title="'.html_value($title).'" data-url="'.html_value($link_data['url']).'" data-description="'.html_value($link_data['description']).'" data-tags="'.html_value(implode(', ', $tag_names)).'" data-public="'.$is_public.'">
		<div class="link_header">
			<a class="link_ahref" href="'.$safe_url.'" target="_blank" rel="noopener noreferrer"><div class="link_ahref_bg">'.html_value($title).'</div></a>
			'.$actions.'
		</div>
		<div class="link_url">'.html_value($link_data['url']).'</div>
		<div class="link_description">'.html_value($link_data['description']).'</div>
		<div class="container_link_tags">'.$stags.'</div>
		<div class="link_posttime">'.html_value($link_data['posttime']).'</div>
	</div>';
}

function tag_html($tag_data)
{
	$count = isset($tag_data['link_count']) ? ' <span class="tag_count">'.(int)$tag_data['link_count'].'</span>' : '';
	return '<div class="container_tag" data-tag-id="'.(int)$tag_data['tag_id'].'" onclick="load_tagid_page('.(int)$tag_data['tag_id'].')">'.html_value($tag_data['tag']).$count.'</div>';
}

function paging_info($total_count, $begin, $end)
{
	$d = new stdClass();
	$d->total_count = $total_count;
	$d->begin = $begin;
	$d->end = $end;
	return $d;
}

function get_focused_links($focus, $payload)
{
	$payload = is_object($payload) ? $payload : new stdClass();
	$begin = isset($payload->begin) ? max(0, (int)$payload->begin) : 0;
	$limit = isset($payload->limit) ? min(50, max(1, (int)$payload->limit)) : 10;
	$tag = isset($payload->tag) && $payload->tag !== null ? (int)$payload->tag : null;
	$search = isset($payload->search) && is_string($payload->search) ? truncate_text($payload->search, 120) : '';
	$mysql = new mysql_link();
	$fetched = $focus
		? $mysql->get_all_personal_links($begin, $limit, $tag, $search)
		: $mysql->get_all_public_links($begin, $limit, $tag, $search);
	$data = new stdClass();
	$data->html = $mysql->errMsg;
	if (count($fetched->links) < 1) {
		$data->html .= ($search !== '' || $tag !== null)
			? '<p class="empty_state">No links match the current filters.</p>'
			: '<p class="empty_state">Unbelievable, there are no links here.</p>';
	} else {
		foreach ($fetched->links as $i => $link) {
			$data->html .= link_html($link, $fetched->tags[$i] ?? array(), $focus);
		}
	}
	$data->active_tag = null;
	if ($tag !== null) {
		$tag_row = $mysql->get_tag_by_id($tag);
		if ($tag_row) {
			$data->active_tag = array('id' => (int)$tag_row['tag_id'], 'name' => (string)$tag_row['tag']);
		}
	}
	$data->paging = paging_info($fetched->total_count, $fetched->start_offset, $fetched->end_offset);
	header('Content-Type: application/json; charset=utf-8');
	echo json_encode($data);
}

function get_tags()
{
	$mysql = new mysql_link();
	$user_id = isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true ? (int)$_SESSION['user_id'] : null;
	$tags = $mysql->get_tags($user_id);
	$html = $mysql->errMsg;
	foreach ($tags as $tag) {
		$html .= tag_html($tag);
	}
	echo $html ?: 'Unbelievable, there are no tags here.';
}

function attemp_login($payload)
{
	$mysql = new mysql_link();
	$login = new login($mysql, $payload);
	return $login->logged_in ? logout_button() : $mysql->errMsg.$login->errMsg.$login->get_login_page();
}

function validate_link_url($url)
{
	$parts = parse_url($url);
	return strlen($url) <= 2048 && $parts && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']) && in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true);
}

function parse_tags_input($raw_tags)
{
	$tags = array();
	foreach (explode(',', (string)$raw_tags) as $tag) {
		$tag = truncate_text($tag, 36);
		if ($tag !== '') {
			$tags[] = $tag;
		}
	}
	return $tags;
}

function process_new_link($payload)
{
	if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
		return 'You must be logged in to add a link.';
	}
	$url = trim($payload['new_link'] ?? '');
	if (!validate_link_url($url)) {
		return 'The URL is invalid. It was not added.';
	}
	$title = truncate_text($payload['new_title'] ?? '', 200);
	if ($title === '') {
		return 'The title field cannot be empty.';
	}
	$is_public = !empty($payload['is_public']) ? 1 : 0;
	$mysql = new mysql_link();
	$mysql->add_link($url, truncate_text($payload['new_desc'] ?? '', 2000), 'fake image link', $title, $is_public);
	$link_id = $mysql->last_insert_id();
	foreach (parse_tags_input($payload['new_tags'] ?? '') as $tag) {
		$mysql->add_tag($tag, $link_id);
	}
	return $mysql->errMsg;
}

function process_edit_link($payload)
{
	if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
		return 'You must be logged in to edit a link.';
	}
	$link_id = filter_var($payload['link_id'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	if ($link_id === false) {
		return 'Invalid link.';
	}
	$url = trim($payload['url'] ?? '');
	if (!validate_link_url($url)) {
		return 'The URL is invalid.';
	}
	$title = truncate_text($payload['title'] ?? '', 200);
	if ($title === '') {
		return 'The title field cannot be empty.';
	}
	$description = truncate_text($payload['description'] ?? '', 2000);
	$is_public = !empty($payload['is_public']) ? 1 : 0;
	$tags = parse_tags_input($payload['tags'] ?? '');
	$mysql = new mysql_link();
	return $mysql->update_link($link_id, $_SESSION['user_id'], $url, $description, $title, $is_public, $tags)
		? 'ok'
		: 'Unable to update this link.';
}

function process_delete_link($payload)
{
	if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
		return 'You must be logged in to delete a link.';
	}
	$link_id = filter_var($payload['link_id'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
	if ($link_id === false) {
		return 'Invalid link.';
	}
	$mysql = new mysql_link();
	return $mysql->delete_link($link_id, $_SESSION['user_id']) ? 'ok' : 'Unable to delete this link.';
}

if ((!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) && !empty($_COOKIE[LINK_REMEMBER_COOKIE]) && (($_POST['q'] ?? '') !== 'logout')) {
	try_auto_login(new mysql_link());
}

if (isset($_GET['q'])) {
	if ($_GET['q'] === 'login') {
		echo isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true ? logout_button() : attemp_login(array());
	}
	if ($_GET['q'] === 'links_page') {
		get_focused_links(isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true, json_decode($_GET['payload'] ?? ''));
	}
	if ($_GET['q'] === 'tags_page') {
		get_tags();
	}
	if ($_GET['q'] === 'new_link_page' && isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
		echo new_link_page();
	}
}

if (isset($_POST['q'])) {
	if (!valid_csrf_token($_POST['csrf_token'] ?? null)) {
		echo 'Invalid request.';
		exit;
	}
	if ($_POST['q'] === 'logout') {
		new logout(new mysql_link());
		echo attemp_login($_POST);
	}
	if ($_POST['q'] === 'login') {
		echo attemp_login($_POST);
	}
	if ($_POST['q'] === 'process_new_link') {
		echo process_new_link($_POST);
	}
	if ($_POST['q'] === 'edit_link') {
		echo process_edit_link($_POST);
	}
	if ($_POST['q'] === 'delete_link') {
		echo process_delete_link($_POST);
	}
}
?>
