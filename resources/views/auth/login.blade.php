






<!DOCTYPE html>
<html lang="en" class="w-full h-full flex justify-center items-center">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>@yield('title') | HRMIS Payroll</title>

    <!-- tailwind cdn -->
    <script src="https://cdn.tailwindcss.com"></script>

</head>
<body class="w-full h-full flex justify-center items-center">

    <main class="w-full h-full
    flex justify-center items-center">

        <div class="w-[24rem] p-3 gap-3 rounded-lg
        flex flex-col items-center
        border border-black">

            <h3 class="w-[95%] p-3 py-[2rem] rounded-lg mt-[-2.5rem]
            text-white text-2xl font-bold text-center
            bg-black">Payroll</h3>

            <div class="w-full gap-1 flex flex-col">
                <label for="" class="font-medium text-black">Username:</label>
                <input type="text" id="" name=""
                    class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600">
                @error('input')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="w-full gap-1 flex flex-col">
                <label for="" class="font-medium text-black">Password:</label>
                <input type="text" id="" name=""
                    class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600">
                @error('input')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="w-full gap-3
            flex flex-row justify-center">

                <button type="submit"
                class="bg-blue-600 px-3 py-2 rounded-lg
                text-white text-md fw-semibold text-center
                hover:bg-blue-800 hover:scale-110
                duration-300 transition">Sign In</button>

            </div>

        </div>

    </main>

</body>
</html>