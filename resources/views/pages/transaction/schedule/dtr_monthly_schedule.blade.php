

    <!-- tailwind cdn -->
    <script src="https://cdn.tailwindcss.com"></script>


<div class="w-full h-full p-4 gap-3
flex flex-col items-center">

    <div class="w-full p-4 rounded-md gap-3
    grid grid-cols-2 justify-center items-center
    bg-gray-100 shadow-md
    border border-gray-400">

        <div class="
        flex justify-center items-center">
            <h3 class="text-lg font-medium">DTR Monthly Schedule</h3>
        </div>

        <form action="" method=""
        class="w-full h-full gap-2
        grid grid-cols-4 items-center"> 

            <h4 class="h-full w-full 
            flex items-center justify-end text-md ">Period</h4>

            <div class="w-full flex flex-col gap-1">
                <select
                    id="role"
                    name="role"
                    class="w-full p-2 border border-black rounded-md outline-none ">

                    <option value="">Month</option>
                    <option value="">January</option>
                    <option value="">February</option>
                    <option value="">March</option>
                    <option value="">April</option>
                    <option value="">May</option>
                    <option value="">June</option>
                    <option value="">July</option>
                    <option value="">August</option>
                    <option value="">September</option>
                    <option value="">October</option>
                    <option value="">November</option>
                    <option value="">December</option>
                </select>
            </div>

            <div class="w-full flex flex-col gap-1">
                <select
                    id="role"
                    name="role"
                    class="w-full p-2 border border-black rounded-md outline-none ">

                    <option value="">2026</option>
                    <option value="">2025</option>
                    <option value="">2024</option>
                    <option value="">2023</option>
                    <option value="">2022</option>
                    <option value="">2021</option>
                    <option value="">2020</option>
                </select>
            </div>


            <button class="bg-orange-600 px-3 py-2 gap-2 rounded-lg
            flex flex-row items-center justify-center
            text-white text-md font-lg
            hover:bg-orange-800 hover:scale-105
            duration-300 transition">View</button>

        </form>

    </div>

    <div class="w-full p-3 gap-3 rounded-md
    flex flex-1 flex-col items-center
    border border-black">

        <div class="w-full p-2 gap-3
        grid grid-cols-2 items-center justify-center">

            <div class="w-full
            flex justify-start">
                <button type="submit"
                class="bg-blue-600 px-6 py-2 rounded-lg
                text-white font-lg hover:bg-blue-800
                hover:scale-110 duration-300 transition">New</button>
            </div>

            <div class="w-full rounded-lg gap-2
            flex flex-row">
                <input type="text" name="search" id="" placeholder="Search"
                class="text-md outline-none px-2 py-1 rounded-lg 
                flex flex-1
                border border-black">

            </div>
        </div>

        

        <div class="w-full flex flex-1 overflow-hidden">
            <div class="w-full h-full border border-black rounded-lg shadow-md flex flex-col">
                <div class="flex-1 overflow-auto">
                    <table class="min-w-full border-collapse text-lg">
                        <thead class="bg-green-600 text-white sticky top-0 z-10">
                            <tr>
                                <th class="px-3 py-1 fw-normal text-left w-[5%]">No.</th>
                                <th class="px-3 py-1 fw-normal text-left">Name</th>
                                <th class="px-3 py-1 fw-normal text-leftw w-[20%]">Action</th>
                            </tr>
                        </thead>
                        <tbody class="overflow-y-auto bg-gray-50 text-gray-700">

                            <tr class="hover:bg-gray-100">
                                <td class="px-2 py-1 text-left border">1</td>
                                <td class="px-2 py-1 text-left border">Harper</td>
                                <td class="px-2 py-1 text-left border gap-3
                                flex flex-row item-center justify-center">

                                    <button class="bg-orange-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-orange-800 hover:scale-110
                                    duration-300 transition">Schedule</button>

                                    <button class="bg-red-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-red-800 hover:scale-110
                                    duration-300 transition">Delete</button>

                                </td>
                            </tr>

                            <tr class="hover:bg-gray-100">
                                <td class="px-2 py-1 text-left border">2</td>
                                <td class="px-2 py-1 text-left border">Harper</td>
                                <td class="px-2 py-1 text-left border gap-3
                                flex flex-row item-center justify-center">

                                    <button class="bg-orange-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-orange-800 hover:scale-110
                                    duration-300 transition">Schedule</button>

                                    <button class="bg-red-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-red-800 hover:scale-110
                                    duration-300 transition">Delete</button>

                                </td>
                            </tr>

                            <tr class="hover:bg-gray-100">
                                <td class="px-2 py-1 text-left border">3</td>
                                <td class="px-2 py-1 text-left border">Harper</td>
                                <td class="px-2 py-1 text-left border gap-3
                                flex flex-row item-center justify-center">

                                    <button class="bg-orange-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-orange-800 hover:scale-110
                                    duration-300 transition">Schedule</button>

                                    <button class="bg-red-600 px-2 py-1 rounded-lg
                                    text-white text-md font-lg
                                    hover:bg-red-800 hover:scale-110
                                    duration-300 transition">Delete</button>

                                </td>
                            </tr>
                        
                        </tbody>
                    </table>
                </div>
            </div>
        </div>


    </div>

</div>