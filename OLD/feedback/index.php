<?php
require 'config.php';
require 'lib.php';

fb_session_start();
$items=fb_read_feedback(FEEDBACK_FILE,FEEDBACK_SHOW_LIMIT);
?>
<!doctype html>
<html>
<head>
<meta charset="utf-8">
<title>Application Feedback</title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>

<h1>Application Feedback</h1>

<?php if(isset($_GET['ok'])): ?>
<div class="ok">Thank you! Feedback saved.</div>
<?php endif; ?>

<div class="card">
<form method="post" action="submit.php">
<input type="hidden" name="csrf" value="<?php echo fb_h(fb_get_csrf()); ?>">

<label>Name *</label>
<input name="name" required>

<label>Email</label>
<input name="email">

<label>App Version</label>
<input name="version">

<label>Rating</label>
<select name="rating">
<option>5</option>
<option>4</option>
<option>3</option>
<option>2</option>
<option>1</option>
</select>

<label>Message *</label>
<textarea name="message" required></textarea>

<button type="submit">Submit</button>
</form>
</div>

<h2>Latest Feedback</h2>

<?php if(empty($items)): ?>
<p>No feedback yet.</p>
<?php endif; ?>

<?php foreach($items as $it): ?>
<div class="card">
<b><?php echo fb_h($it['name']); ?></b>
(<?php echo (int)$it['rating']; ?>/5)
<br>
<small><?php echo fb_h($it['created_at']); ?></small>
<p><?php echo nl2br(fb_h($it['message'])); ?></p>
</div>
<?php endforeach; ?>

</body>
</html>
