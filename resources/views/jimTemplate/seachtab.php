

<div class="border-2 border-gray-900 bg-gray-900 rounded-lg shadow-md flex flex-row items-center justify-center p-2 overflow-hidden">
    <form action="" method="post" class="w-full h-full flex items-center justify-center gap-2">
        <input 
            type="text" 
            name="search" 
            placeholder="Search..."
            class="flex-1 px-3 py-2 border border-gray-900 rounded-lg bg-white text-black 
            placeholder-gray-400 focus:outline-none focus:ring-2 focus:ring-blue-500">
        <button 
        type="submit"
        class="bg-blue-600 hover:bg-blue-700 text-white px-4 py-2 rounded-lg transition"
        >
        Search
        </button>
    </form>
</div>

<form  action="farmers.php" method="post"
class="w-full bg-gray-800 rounded-3 p-2 gap-2 flex flex-row items-center">
    <input type="text" name="search" id="" placeholder="Search farmer"
    class="text-md outline-none p-1 rounded-2 flex-1">
    <button type="submit"
    class="bg-blue-600 px-2 py-1 rounded-2
        text-white fw-semibold hover:bg-blue-800 
        hover:scale-110 duration-300 transition">Search</button>
</form>