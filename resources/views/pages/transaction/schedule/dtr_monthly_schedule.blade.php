

@extends('layouts.app')

@section('title', 'Transaction')

@section('content')

<!-- tailwind cdn -->
<script src="https://cdn.tailwindcss.com"></script>

<!-- bootstrap pooper -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<div class="w-full h-full p-1 gap-2 
flex flex-col items-center">

    <!-- head -->
    <div class="w-full shrink-0">
        <div class="w-full p-3 rounded-md gap-3
        grid grid-cols-2 justify-center items-center
        sticky t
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
    </div>

    <!-- body -->
    <div class="w-full flex-1 overflow-y-auto gap-2 p-2
    flex flex-col">
        <div class="w-full p-0 gap-3 rounded-md
        flex flex-1 flex-col items-center">

            <div class="w-full p-2 gap-3
            grid grid-cols-2 items-center justify-center">

                <div class="w-full
                flex justify-start">
                    <button type="submit"
                    class="bg-blue-600 px-6 py-2 rounded-lg
                    text-white font-lg hover:bg-blue-800 hover:scale-105 transition duration-200"
                    data-bs-toggle="modal"
                    data-bs-target="#peirosihfkjds"
                    >New</button>

                    <!-- modal -->
                    <div class="modal fade z-[999]" id="peirosihfkjds" tabindex="-1">
                        <div class="modal-dialog modal-lg modal-dialog-centered">
                            <div class="modal-content h-[85vh] flex flex-col overflow-hidden rounded-4 shadow-lg">
                                <!-- modal head -->
                                <div class="p-4 border-b bg-white shrink-0">
                                    <h3 class="w-full
                                    text-2xl font-medium
                                    flex justify-center">Employee List</h3>
                                </div>

                                <!-- modal body -->
                                <div class="flex-1 overflow-y-auto p-2 gap-3
                                flex flex-col">

                                    <div class="w-full
                                    flex justify-end">
                                        <div class="w-[20rem] rounded-lg gap-2
                                        flex flex-row">
                                            <label for="" class="
                                            flex items-center">Search: </label>
                                            <input type="text" name="search" id="" placeholder="Enter here.."
                                            class="text-md outline-none px-2 py-1 rounded-lg 
                                            flex flex-1
                                            border border-black">
                                        </div>
                                    </div>

                                    <div class="w-full h-[500px] flex flex-col border border-gray-400 rounded-lg shadow-md overflow-hidden">
                                        <div class="flex-1 overflow-y-auto">
                                            <table class="min-w-full border-collapse text-sm">
                                                <thead class="bg-gray-200 text-black sticky top-0 z-10">
                                                    <tr>
                                                        <th class="px-3 py-2 text-left w-[5%]">No.</th>
                                                        <th class="px-3 py-2 text-left">Code</th>
                                                        <th class="px-3 py-2 text-left">Name</th>
                                                        <th class="px-3 py-2 text-left">Designation</th>
                                                        <th class="px-3 py-2 text-left">Department</th>
                                                        <th class="px-3 py-2 text-left">Branch</th>
                                                        <th class="px-3 py-2 text-center w-[10%]">Action</th>
                                                    </tr>
                                                </thead>
                                                <tbody class="bg-gray-50 text-gray-700">

                                                    <tr class="hover:bg-gray-100 transition">
                                                        <td class="px-3 py-2 border">1</td>
                                                        <td class="px-3 py-2 border">EMP001</td>
                                                        <td class="px-3 py-2 border">Harper</td>
                                                        <td class="px-3 py-2 border">Manager</td>
                                                        <td class="px-3 py-2 border">HR</td>
                                                        <td class="px-3 py-2 border">Main</td>
                                                        <td class="px-3 py-2 border text-center">
                                                            <button
                                                                class="bg-blue-600 px-3 py-1 rounded-md text-white hover:bg-blue-800 hover:scale-105 transition">
                                                                Add
                                                            </button>
                                                        </td>
                                                    </tr>

                                                </tbody>
                                            </table>

                                        </div>
                                    </div>
                                </div>


                            </div>
                        </div>
                    </div>
                    <!-- /modal -->
                </div>

                <div class="w-full rounded-lg gap-2
                flex flex-row">
                    <label for="" class="
                    flex items-center">Search: </label>
                    <input type="text" name="search" id="" placeholder="Enter here.."
                    class="text-md outline-none px-2 py-1 rounded-lg 
                    flex flex-1
                    border border-black">
                </div>
            </div>

            <div class="w-full min-h-[20rem] flex flex-1 overflow-hidden rounded-lg
            border border gray-400 shadow-md">
                <div class="w-full h-full rounded-lg shadow-md flex flex-col">
                    <div class="flex-1 overflow-auto">
                        <table class="min-w-full border-collapse text-lg bordered">
                            <thead class="bg-gray-200 text-black sticky top-0 z-10 rounded-lg">
                                <tr>
                                    <th class="px-3 py-2 fw-normal text-left w-[5%]">No.</th>
                                    <th class="px-3 py-2 fw-normal text-left">Name</th>
                                    <th class="px-3 py-2 fw-normal text-leftw w-[20%]">Action</th>
                                </tr>
                            </thead>
                            <tbody class="overflow-y-auto bg-gray-50 text-gray-700 min-h-[10rem]">

                                <tr class="hover:bg-gray-100">
                                    <td class="px-2 py-1 text-left border">1</td>
                                    <td class="px-2 py-1 text-left border">Harper</td>
                                    <td class="px-2 py-1 text-left border gap-3
                                    flex flex-row item-center justify-center">

                                        <button class="bg-orange-600 px-2 py-1 rounded-lg
                                        text-white text-md font-lg
                                        hover:bg-orange-800 hover:scale-110
                                        duration-300 transition"
                                        data-bs-toggle="modal"
                                        data-bs-target="#kiuyriwerihxm"
                                        >Schedule</button>
                                        <!-- modal -->
                                        <div class="modal fade z-[999]" id="kiuyriwerihxm" tabindex="-1">
                                            <div class="modal-dialog modal-lg modal-dialog-centered">
                                                <div class="modal-content h-[85vh] flex flex-col overflow-hidden rounded-lg shadow-lg">

                                                    <!-- modal head -->
                                                    <div class="p-3 border-b bg-white shrink-0 rounded-lg">
                                                        <h2 class="w-full p-2 rounded-lg
                                                        text-center text-2xl font-lg
                                                        text-black">Monthly Schedule</h2>
                                                        
                                                        <p class="w-full"> Name: Harper Harper</p>
                                                    </div>

                                                    <!-- modal body -->
                                                    <div class="flex-1 overflow-y-auto p-2 gap-2 
                                                    flex flex-col">

                                                        <div class="w-full flex flex-1 overflow-hidden">
                                                            <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">
                                                                <div class="flex-1 overflow-auto">
                                                                    <table class="min-w-full border-collapse">
                                                                        <thead class="bg-gray-200 text-black sticky top-0 z-10
                                                                        text-center">
                                                                            <tr>
                                                                                <th rowspan="2" class="border border-black p-2 font-normal text-lg">Day</th>
                                                                                <th colspan="2" class="border border-black p-2 font-normal text-lg">AM</th>
                                                                                <th colspan="2" class="border border-black p-2 font-normal text-lg">PM</th>
                                                                            </tr>
                                                                            <tr>
                                                                                <th class="border border-black p-2 font-normal text-lg">IN</th>
                                                                                <th class="border border-black p-2 font-normal text-lg">OUT</th>
                                                                                <th class="border border-black p-2 font-normal text-lg">IN</th>
                                                                                <th class="border border-black p-2 font-normal text-lg">OUT</th>
                                                                            </tr>
                                                                        </thead>
                                                                        <tbody class="overflow-y-auto bg-gray-50 text-gray-700">

                                                                            <tr class="hover:bg-gray-100">
                                                                                <td class="px-2 py-1 text-left border">Harper</td>
                                                                                <td class="px-2 py-1 text-left border">Harper</td>
                                                                                <td class="px-2 py-1 text-left border">Harper</td>
                                                                                <td class="px-2 py-1 text-left border">Harper</td>
                                                                                <td class="px-2 py-1 text-left border">Harper</td>
                                                                            </tr>
                                                                        
                                                                        </tbody>
                                                                    </table>
                                                                </div>
                                                            </div>
                                                        </div>
                                                    </div>

                                                </div>
                                            </div>
                                        </div>
                                        <!-- /modal -->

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


</div>

@endsection