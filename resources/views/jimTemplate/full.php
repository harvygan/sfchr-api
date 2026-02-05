<?php
    include 'include/session.php';
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <?php include 'include/title.php';?>
    
    <!-- Custom CSS -->
    <link rel="stylesheet" href="asset/css/input.css">

    <!-- Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>

    <!-- Bootstrap CSS -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/css/bootstrap.min.css" rel="stylesheet" crossorigin="anonymous">

    <!-- Bootstrap Bundle JS (includes Popper) -->
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.8/dist/js/bootstrap.bundle.min.js" crossorigin="anonymous"></script>
</head>
<body class="w-screen h-screen flex flex-row justify-center overflow-hidden bg-white">

    <!-- aside -->
    <?php include 'include/aside.php' ?>

    <main class="h-full w-full flex flex-1 flex-col p-2 gap-2
    items-center overflow-y-auto"
    style="scrollbar-width: none;">

        <!-- header -->
        <?php include 'include/header.php'; ?>

        <?php if($_SESSION['role']=='admin'): ?>
            <!-- admin content -->
            <div class="flex flex-col items-center w-full h-full p-1 gap-2">
                
            </div>
        <?php else: ?>
            <!-- user content -->
            <div class="flex flex-col justify-center w-full h-full p-1 gap-2">

            </div>
        <?php endif; ?>

    </main>

</body>
</html>