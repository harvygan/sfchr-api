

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
            <h3 class="text-xl font-medium">Withholding Tax</h3>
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
                <div class=""></div>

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

            <!-- content -->
            <div class="w-full flex flex-1 overflow-hidden">
                <div class="w-full h-full border border-gray-200 rounded-lg shadow-md flex flex-col">

                    <div class="flex-1 overflow-y-auto">

                        <table class="min-w-full border-collapse text-md">
                            <thead class="bg-gray-200 text-black sticky top-0 z-10">
                                <tr>
                                    <th class="px-3 py-2 text-left w-[5%]">No</th>
                                    <th class="px-3 py-2 text-left">Name</th>
                                    <th class="px-3 py-2 text-left w-[30%]">Department</th>
                                </tr>
                            </thead>

                            <tbody class="bg-gray-50 text-gray-700">
                                <tr class="hover:bg-gray-100">
                                    <td class="px-2 py-1 border">1</td>
                                    <td class="px-2 py-1 border">Harper</td>
                                    <td class="px-2 py-1 border
                                    flex items-center">
                                        <div class="w-full gap-1 flex flex-col">
                                            <select
                                                name=""
                                                class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600 bg-white">
                                                <option value=""></option>
                                                <option value="1">S/ME</option>
                                                <option value="1">ME1/S1</option>
                                                <option value="1">ME2/S2</option>
                                                <option value="1">ME3/S3</option>
                                                <option value="1">ME4/S4</option>
                                                <option value="1">New Tax</option>
                                            </select>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>

                    </div>
                </div>
            </div>
            <!-- /content -->

        </div>

    </div>

</div>

@endsection