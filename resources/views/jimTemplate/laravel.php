
<!DOCTYPE html>
<html lang="en" class="w-screen h-screen @yield('padding', 'p-2')">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') | {{ config('app.name') }}</title>

    <!-- bootstrap cdn -->
    <link
    href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
    rel="stylesheet"
    >
    <!-- /bootstrap -->

    <!-- js popper -->
    <script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
    ></script>
    <!-- /js popper -->

    <!-- tailwind -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- /tailwind -->

</head>
<body class="w-full h-full gap-2
flex flex-col items-center">

    @yield('clean')

</body>
</html>
