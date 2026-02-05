




        <div class="w-[24rem] p-3 gap-3 rounded-lg
        flex flex-col items-center
        border border-black">

            <h3 class="w-[95%] p-3 rounded-lg mt-[-2.5rem]
            text-white text-2xl font-bold text-center
            bg-black">Form</h3>

            <div class="w-full gap-1 flex flex-col">
                <label for="" class="font-medium text-black">Input:</label>
                <input type="text" id="" name=""
                    class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600"
                    value="{{ old() }}">
                @error('input')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="w-full gap-1 flex flex-col">
                <label for="" class="font-medium text-black">Input:</label>
                <input type="text" id="" name=""
                    class="w-full p-1 border border-black rounded-md outline-none focus:border-red-600"
                    value="{{ old() }}">
                @error('input')<p class="text-sm text-red-600">{{ $message }}</p>@enderror
            </div>

            <div class="w-full gap-3
            flex flex-row justify-center">

                <a href=""
                class="bg-red-600 px-3 py-2 rounded-lg
                text-white text-md fw-semibold text-center
                hover:bg-red-800 hover:scale-110
                duration-300 transition">Cancel</a>

                <a href=""
                class="bg-blue-600 px-3 py-2 rounded-lg
                text-white text-md fw-semibold text-center
                hover:bg-blue-800 hover:scale-110
                duration-300 transition">Submit</a>

            </div>

        </div>
