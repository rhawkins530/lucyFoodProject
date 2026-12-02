<?php
session_cache_expire(30);
session_start();

// Clear and destroy session
session_unset();
session_destroy();
session_write_close();
?>
<html>
    <head>
        <meta HTTP-EQUIV="REFRESH" content="2; url=index.php">
        <?php require('universal.inc') ?>
        <!-- Dark mode (this page doesn't include header.php, which loads it on other pages) -->
        <link rel="stylesheet" href="css/dark.css">
        <script>
            if (localStorage.getItem('theme') === 'dark') {
                document.documentElement.setAttribute('data-theme', 'dark');
            }
        </script>
        <title>Logging Out</title>
    </head>
    <body>
        <nav>
            <span id="nav-top">
                <span class="logo">
                    <img id="menu-toggle" src="images/menu.png">
                </span>
            </span>
        </nav>
        <main>
            <p class="centered" style="background-color: #207BC1; color: white; padding: 1rem; border-radius: 1rem; margin-bottom: 1rem; text-align: center;">You have        
  been logged out.</p>
        </main>
    </body>
</html>
