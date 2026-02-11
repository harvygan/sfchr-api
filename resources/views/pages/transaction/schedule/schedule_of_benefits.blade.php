

@extends('layouts.app')

@section('title', 'Transactions')

@section('content')

<!-- tailwind cdn -->
<script src="https://cdn.tailwindcss.com"></script>

<!-- bootstrap pooper -->
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>


<div class="w-full h-full p-3 gap-3
flex flex-col">

    <!-- head -->
    <div class="w-full shrink-0">
        <div class="w-full p-4 gap-2 rounded-lg sticky top-1
        flex fles-row
        bg-gray-100 shadow-md
        border border-gary-400">
            
            <h4 class="text-lg font-ligth whitespace-nowrap
            flex items-center">Monthly Period: </h4>
            <div class="w-full flex flex-col gap-1">
                <select name="type"
                class="w-[15rem] px-2 py-1 border border-black rounded-md outline-none">
                    <option value="">15th of the Month</option>
                    <option value="">30th of the Month</option>
                    <option value="">15th & 30th of the Month</option>
                </select>
            </div>


        </div>
    </div>

    <!-- body -->
    <div class="w-full flex-1 overflow-y-auto gap-2 p-2
    flex flex-col">    
    
        <div class="w-full">
            <button class="bg-blue-600 px-3 py-2 rounded-lg
            text-white text-md fw-semibold
            hover:bg-blue-800 hover:scale-110
            duration-300 transition"
            data-bs-toggle="modal"
            data-bs-target="#fjaw883troi"
            >Add New</button>

            <!-- modal -->
                <div class="modal fade z-[9999]" id="fjaw883troi" tabindex="-1">
                    <div class="modal-dialog modal-xl modal-dialog-centered">
                        <div class="modal-content h-[85vh] flex flex-col overflow-hidden rounded-lg shadow-lg">

                            <!-- modal header-->
                            <div class="p-4 border-b bg-white shrink-0">
                                <h3 class="w-full 
                                text-center text-2xl font-medium">Add New</h3>
                            </div>

                            <!-- modal body -->
                            <div class="flex-1 overflow-y-auto p-2 gap-2 
                            flex flex-col">

                                <div class="w-full px-4
                                grid grid-cols-2">
                                    <button class="w-[6rem] bg-blue-600 px-3 py-2 rounded-lg
                                    text-white text-md fw-semibold whitespace-nowrap
                                    hover:bg-blue-800 hover:scale-110
                                    duration-300 transition">Add New</button>

                                    <div class="w-full rounded-lg gap-2
                                    flex flex-row">
                                        <label for="" class="flex items-center">Search: </label>
                                        <input type="text" name="search" id="" placeholder="Search"
                                        class="text-md outline-none px-2 py-1 rounded-lg 
                                        flex flex-1
                                        border border-black">
                                    </div>

                                </div>

                                <div class="w-full flex flex-1 overflow-hidden">
                                    <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">

                                        <div class="flex-1 overflow-y-auto">

                                            <table class="min-w-full border-collapse text-md">
                                                <thead class="bg-gray-200 text-black sticky top-0 z-10">
                                                    <tr>
                                                        <th class="px-3 py-2 text-left w-[5%]">No.</th>
                                                        <th class="px-3 py-2 text-left">Code</th>
                                                        <th class="px-3 py-2 text-left">Benefits</th>
                                                        <th class="px-3 py-2 text-left w-[15%]">Action</th>
                                                    </tr>
                                                </thead>

                                                <tbody class="bg-gray-50 text-gray-700">
                                                    <tr class="hover:bg-gray-100">
                                                        <td class="px-2 py-1 border">1</td>
                                                        <td class="px-2 py-1 border">1000</td>
                                                        <td class="px-2 py-1 border">Credit</td>
                                                        <td class="px-2 py-1 border
                                                        flex items-center justify-center">
                                                            <button class="bg-orange-600 px-3 py-2 rounded-lg
                                                            text-white text-md fw-semibold whitespace-nowrap
                                                            hover:bg-orange-800 hover:scale-110
                                                            duration-300 transition">Select</button>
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
                </div>
            <!-- /modal -->

        </div>

        <div class="w-full flex flex-1 overflow-hidden">
            <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">

                <div class="flex-1 overflow-y-auto">

                    <table class="min-w-full border-collapse text-md">
                        <thead class="bg-gray-200 text-black sticky top-0 z-10 py-2">
                            <tr>
                                <th class="px-3 py-2 text-left">Description</th>
                                <th class="px-3 py-2 text-left">Amount</th>
                                <th class="px-3 py-2 text-left">Type</th>
                                <th class="px-3 py-2 text-left">Date Time</th>
                            </tr>
                        </thead>

                        <tbody class="bg-gray-50 text-gray-700">
                            <tr class="hover:bg-gray-100">
                                <td class="px-2 py-1 border">Harper</td>
                                <td class="px-2 py-1 border">1000</td>
                                <td class="px-2 py-1 border">Credit</td>
                                <td class="px-2 py-1 border
                                flex justify-center items-center">
                                    <button class="bg-red-600 px-3 py-2 rounded-lg
                                    text-white text-md fw-semibold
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

@endsection