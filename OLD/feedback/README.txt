Feedback (PHP 5.3+ compatible, Apache 2.2)

Install into:
http://lradio.in/feedback/

1) Upload all files to your /feedback/ directory.
2) Make sure Apache can write to /feedback/data/
   Example (Debian):
   chown -R www-data:www-data data
   chmod 775 data
   chmod 664 data/feedback.ndjson

If .htaccess causes 500 error, rename data/.htaccess and protect
the folder in your VirtualHost config instead.
