

<div class="modal fade" id="" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog" style="width: 22rem;">
        <div class="modal-content border-0 shadow-lg rounded-3">

        </div>
    </div>
</div>

<div class="modal fade" id="" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog" style="width: 22rem;">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <form action="" method="post"
            class="w-full flex flex-col items-center p-4 gap-3">
            
            </form>
        </div>
    </div>
</div>

<!-- view supplier modal -->
<div class="modal fade" id="viewSupplier<?= $row['id'] ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered w-[22rem]">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <form action="" method="post" validate
            class="w-full flex flex-col items-center p-4 gap-3">

                <h3 class="text-center text-xl fw-medium">Supplier</h3>

                <div class="input-wrapper w-full">
                    <input type="text" id="" name="" class="input-field" required placeholder=" ">
                    <label for="">Input:</label>
                </div>

                <div class="flex items-center p-2">
                    <button class="bg-blue-600 px-3 py-2 rounded-md
                    text-white text-md fw-medium
                    hover:bg-blue-800 hover:scale-110
                    duration-300 transition">Update</button>
                </div>

            </form>
        </div>
    </div>
</div>