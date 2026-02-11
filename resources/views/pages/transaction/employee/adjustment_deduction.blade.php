@extends('layouts.app')

@section('title', 'Transactions')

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
        <div class="w-full p-3 rounded-md gap-3 sticky top-1
        grid grid-cols-2 justify-center items-center
        bg-gray-100 shadow-mde
        border border-gray-400">
            <h3 class="text-xl py-3 font-medium">Adjustment Benefit</h3>

            <!-- head toll -->
            <div class="gap-2
            flex flex-1 flex-row items-center justify-end">

                <label for="" class="whitespace-nowrap">Month Period</label>

                <!-- month -->
                <div class="w-full gap-1 flex flex-col">
                    <select
                        name=""
                        class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                        <option value=""></option>
                        <option value="1">January</option>
                        <option value="1">February</option>
                        <option value="1">March</option>
                        <option value="1">April</option>
                        <option value="1">May</option>
                        <option value="1">June</option>
                        <option value="1">July</option>
                        <option value="1">August</option>
                        <option value="1">September</option>
                        <option value="1">October</option>
                        <option value="1">November</option>
                        <option value="1">December</option>
                    </select>

                </div>

                <!-- year -->
                <div class="w-full gap-1 flex flex-col">
                    <select
                        name=""
                        class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                        <option value=""></option>
                        <option value="1">2026</option>
                        <option value="1">2025</option>
                        <option value="1">2024</option>
                    </select>
                </div>

                <!-- select type -->
                <div class="w-full gap-1 flex flex-col">
                    <select
                        name=""
                        class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                        <option value=""></option>
                        <option value="">15th of the month</option>
                        <option value="">30th of the month</option>
                    </select>
                </div>

                <!-- action button -->
                <button class="bg-orange-600 px-3 py-2 rounded-lg
                text-white text-md font-normal whitespace-nowrap
                hover:bg-orange-800 hover:scale-110
                duration-300 transition">View</button>

            </div>
            <!-- /head toll -->

        </div>
    </div>

    <!-- body -->
    <div class="w-full flex-1 overflow-y-auto gap-2 p-2
    flex flex-col">
        <div class="w-full p-0 gap-3 rounded-md
        flex flex-1 flex-col items-center">
            <!-- body tool -->
            <div class="w-full p-2 gap-3
            grid grid-cols-2 items-center justify-center">
                <button type="submit"
                class="w-[7rem] bg-blue-600 px-6 py-2 rounded-lg whitespace-nowrap
                text-white font-lg hover:bg-blue-800 hover:scale-105 transition duration-200"
                data-bs-toggle="modal"
                data-bs-target="#firstModal"
                >Add New</button>

                <!-- 1st modal -->
                <div class="modal fade" id="firstModal" tabindex="-1">
                    <div class="modal-dialog modal-md">
                        <div class="modal-content p-4">

                            <!-- modal header-->
                            <div class="p-3 border-b bg-white shrink-0">
                                <h3 class="w-full
                                text-2xl font-medium
                                flex justify-center">Add Record</h3>
                            </div>

                            <!-- modal body -->
                            <div class="p-2 gap-2 
                            grid grid-cols-4">
                            
                                <!-- benefit -->
                                    <label class="font-medium text-black col-span-1
                                    flex items-center">Deduction:</label>
                                    <select
                                        name=""
                                        class="w-full p-1 col-span-3
                                        border border-black rounded-md outline-none focus:border-red-600 bg-white">
                                        <option value=""></option>
                                        <option value="">Philhealth Contribution</option>
                                        <option value="">SSS Contribution</option>
                                        <option value="">Pag-Ibig Salary Loan</option>
                                    </select>

                                <!-- name -->
                                    <label for="" class="font-medium text-black col-span-1">Name</label>
                                    <input type="text" id="" name=""
                                    class="w-full flex flex-1 p-1 col-span-2
                                    border border-black rounded-md outline-none focus:border-red-600">

                                    <button id="openSecond" class="bg-orange-600 px-2 py-1 rounded-lg col-span-1
                                    text-white text-md font-normal whitespace-nowrap
                                    hover:bg-orange-800 hover:scale-110
                                    duration-300 transition">Search</button>


                                <!-- amount -->
                                    <label for="" class="font-medium text-black col-span-1">Amount:</label>
                                    <input type="text" id="" name=""
                                        class="w-full p-1 col-span-3
                                        border border-black rounded-md outline-none focus:border-red-600">

                                <!-- post period -->

                                    <label for="" class="font-medium text-black col-span-1
                                    whitespace-nowrap">Post Period</label>

                                    <!-- month -->
                                    <div class="w-full gap-1 flex flex-col col-span-1">
                                        <select
                                            name=""
                                            class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                                            <option value=""></option>
                                            <option value="1">January</option>
                                            <option value="1">February</option>
                                            <option value="1">March</option>
                                            <option value="1">April</option>
                                            <option value="1">May</option>
                                            <option value="1">June</option>
                                            <option value="1">July</option>
                                            <option value="1">August</option>
                                            <option value="1">September</option>
                                            <option value="1">October</option>
                                            <option value="1">November</option>
                                            <option value="1">December</option>
                                        </select>

                                    </div>

                                    <!-- year -->
                                    <div class="w-full gap-1 flex flex-col col-span-1">
                                        <select
                                            name=""
                                            class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                                            <option value=""></option>
                                            <option value="1">2026</option>
                                            <option value="1">2025</option>
                                            <option value="1">2024</option>
                                        </select>
                                    </div>

                                    <!-- select type -->
                                    <div class="w-full gap-1 flex flex-col col-span-1">
                                        <select
                                            name=""
                                            class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                                            <option value=""></option>
                                            <option value="">15th of the month</option>
                                            <option value="">30th of the month</option>
                                        </select>
                                    </div>

                                <!-- action -->
                                <div class="w-full gap-2 col-span-4
                                flex flex-row justify-center items-center">

                                    <button class="bg-red-600 px-3 py-2 rounded-lg
                                    text-white text-md font-normal whitespace-nowrap
                                    hover:bg-red-800 hover:scale-110
                                    duration-300 transition">Save</button>

                                    <button class="bg-blue-600 px-3 py-2 rounded-lg
                                    text-white text-md font-normal whitespace-nowrap
                                    hover:bg-blue-800 hover:scale-110
                                    duration-300 transition">New</button>

                                </div>

                            </div>


                        </div>
                    </div>
                </div>
                <!-- /1st modal -->

                <!-- 2nd modal -->
                <div class="modal fade z-[9999]" id="secondModal" tabindex="-1">
                    <div class="modal-dialog modal-lg modal-dialog-centered">
                        <div class="modal-content h-[85vh] flex flex-col overflow-hidden rounded-lg shadow-lg">

                            <!-- modal header-->
                            <div class="p-4 border-b bg-white shrink-0">
                                <h3 class="w-full
                                text-2xl font-medium
                                flex justify-center">Employee list</h3>
                            </div>

                            <!-- modal body -->
                            <div class="flex-1 overflow-y-auto p-2 gap-2 
                            flex flex-col">
                                <!-- modal tool -->
                                <div class="w-full p-2 gap-3
                                grid grid-cols-2 items-center justify-center">

                                    <div class=""></div>

                                    <div class="rounded-lg gap-2
                                    flex flex-row">
                                        <label for="" class="
                                        flex items-center">Search: </label>
                                        <input type="text" name="search" id="" placeholder="Enter here.."
                                        class="text-md outline-none px-2 py-1 rounded-lg 
                                        flex flex-1
                                        border border-black">
                                    </div>
                                </div>
                                <!-- /modal tool -->

                                <!-- modal table -->
                                <div class="w-full flex flex-1 overflow-hidden">
                                    <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">

                                        <div class="flex-1 overflow-y-auto">

                                            <table class="min-w-full border-collapse text-md">
                                                <thead class="bg-gray-200 text-black sticky top-0 z-10">
                                                    <tr>
                                                        <th class="px-3 py-2 text-left w-[5%]">No</th>
                                                        <th class="px-3 py-2 text-left">Code</th>
                                                        <th class="px-3 py-2 text-left">Name</th>
                                                        <th class="px-3 py-2 text-left">Designation</th>
                                                        <th class="px-3 py-2 text-left">Department</th>
                                                        <th class="px-3 py-2 text-left">Branch</th>
                                                    </tr>
                                                </thead>

                                                <tbody class="bg-gray-50 text-gray-700">
                                                    <tr class="hover:bg-gray-100">
                                                        <td class="px-2 py-1 border">1</td>
                                                        <td class="px-2 py-1 border">Harper</td>
                                                        <td class="px-2 py-1 border">Harper</td>
                                                        <td class="px-2 py-1 border">Harper</td>
                                                        <td class="px-2 py-1 border">Harper</td>
                                                        <td class="px-2 py-1 border">Harper</td>
                                                    </tr>
                                                </tbody>
                                            </table>

                                        </div>
                                    </div>
                                </div>
                                <!-- /modal table -->

                            </div>

                        </div>
                    </div>
                </div>
                <!-- /2nd modal -->

                <!-- modal js suport -->
                <script>

                    document.getElementById('openSecond').addEventListener('click', function () {
                        const firstModal = bootstrap.Modal.getInstance(
                            document.getElementById('firstModal')
                        );

                        const secondModal = new bootstrap.Modal(
                            document.getElementById('secondModal')
                        );

                        firstModal.hide();
                        secondModal.show();
                    });

                    // 2nd modal close -> reopen first
                    document.getElementById('secondModal').addEventListener('hidden.bs.modal', function () {
                        const firstModal = new bootstrap.Modal(
                            document.getElementById('firstModal')
                        );
                        firstModal.show();
                    });
                </script>
                <!-- /modal js suport -->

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
            <!-- /body tool -->

            <!-- body content -->
            <div class="w-full flex flex-1 overflow-hidden">
                <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">

                    <div class="flex-1 overflow-y-auto">

                        <table class="min-w-full border-collapse text-md">
                            <thead class="bg-gray-200 text-black sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-2 text-left w-[5%]">No</th>
                                    <th class="px-3 py-2 text-left">Name</th>
                                    <th class="px-3 py-2 text-left">Amount</th>
                                    <th class="px-3 py-2 text-left">Benefit</th>
                                    <th class="px-3 py-2 text-left">Month</th>
                                    <th class="px-3 py-2 text-left">Year</th>
                                    <th class="px-3 py-2 text-left">Period</th>
                                </tr>
                                </tr>
                            </thead>

                            <tbody class="bg-gray-50 text-gray-700">
                                <tr class="hover:bg-gray-100">
                                    <td class="px-2 py-1 border">1</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                </tr>
                            </tbody>
                        </table>

                    </div>
                </div>
            </div>
            <!-- /body content -->


        </div>

    </div>

</div>

@endsection