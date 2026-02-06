// Initialize variables to store sales data
let salesItems = [];
let subTotal = 0;
let tax = 0;
let discount = 0;
let total = 0;
let editingIndex = -1;

// Format number as currency
function formatCurrency(number) {
  return "₱" + number.toFixed(2).replace(/\d(?=(\d{3})+\.)/g, "$&,");
}

// Function to add item to the sales table
function addItem() {
  const productName = document.getElementById("productName").value;
  const strength = document.getElementById("strength").value;
  const quantity = document.getElementById("quantity").value;
  const price = document.getElementById("price").value;

  if (!productName || !strength || !quantity || !price) {
    showNotification("Please fill in all fields", "error");
    return;
  }

  const total = quantity * price;
  const table = document
    .getElementById("salesTable")
    .getElementsByTagName("tbody")[0];

  if (editingIndex === -1) {
    // Add new item
    const newRow = table.insertRow();
    newRow.innerHTML = createRowHTML(
      productName,
      strength,
      quantity,
      price,
      total
    );

    // Add to summary items
    const summaryItems = document.getElementById("summaryItems");
    const itemEntry = document.createElement("div");
    itemEntry.className = "item-entry";
    itemEntry.innerHTML = `
            <div class="item-name">
                <span>${productName} ${strength}mg @₱${price}</span>
            </div>
            <div class="item-details">
                <div class="quantity">Quantity: ${quantity}</div>
                <div class="total">₱${total.toFixed(2)}</div>
            </div>
        `;
    summaryItems.appendChild(itemEntry);

    // Add animation to new row
    newRow.style.animation = "fadeIn 0.3s ease-out";
    showNotification("Item added successfully", "success");
  } else {
    // Update existing item
    const row = table.rows[editingIndex];
    row.innerHTML = createRowHTML(
      productName,
      strength,
      quantity,
      price,
      total
    );

    // Update summary item
    const summaryItems = document.getElementById("summaryItems");
    const itemEntry = summaryItems.children[editingIndex];
    if (itemEntry) {
      itemEntry.innerHTML = `
                <div class="item-name">
                    <span>${productName} ${strength}mg @₱${price}</span>
                </div>
                <div class="item-details">
                    <div class="quantity">Quantity: ${quantity}</div>
                    <div class="total">₱${total.toFixed(2)}</div>
                </div>
            `;
    }

    editingIndex = -1;
    document.querySelector(".add-btn").textContent = "Add Item";
    showNotification("Item updated successfully", "success");
  }

  // Clear input fields
  clearInputFields();
  updateTotals();
}

function createRowHTML(productName, strength, quantity, price, total) {
  return `
        <td>${productName}</td>
        <td>${strength}</td>
        <td>${quantity}</td>
        <td>₱${price}</td>
        <td>₱${total.toFixed(2)}</td>
        <td class="action-btns">
            <button onclick="editItem(this)" class="edit-btn">Edit</button>
            <button onclick="deleteItem(this)" class="delete-btn">Delete</button>
        </td>
    `;
}

function editItem(button) {
  const row = button.closest("tr");
  const cells = row.cells;

  document.getElementById("productName").value = cells[0].textContent;
  document.getElementById("strength").value = cells[1].textContent;
  document.getElementById("quantity").value = cells[2].textContent;
  document.getElementById("price").value = cells[3].textContent.replace(
    "₱",
    ""
  );

  editingIndex = row.rowIndex - 1;
  document.querySelector(".add-btn").textContent = "Update Item";
}

function deleteItem(button) {
  // Create custom confirmation dialog
  const confirmDialog = document.createElement("div");
  confirmDialog.className = "confirm-dialog";
  confirmDialog.innerHTML = `
        <div class="confirm-content">
            <h3>Confirm Delete</h3>
            <p>Are you sure you want to delete this item?</p>
            <div class="confirm-buttons">
                <button class="confirm-btn cancel">Cancel</button>
                <button class="confirm-btn delete">Delete</button>
            </div>
        </div>
    `;
  document.body.appendChild(confirmDialog);

  // Add styles for the confirmation dialog
  const style = document.createElement("style");
  style.textContent = `
        .confirm-dialog {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            bottom: 0;
            background: rgba(0, 0, 0, 0.5);
            display: flex;
            align-items: center;
            justify-content: center;
            z-index: 1000;
            animation: fadeIn 0.3s ease-out;
        }

        .confirm-content {
            background: white;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
            width: 90%;
            max-width: 400px;
            text-align: center;
        }

        .confirm-content h3 {
            margin: 0 0 15px 0;
            color: #333;
            font-size: 18px;
        }

        .confirm-content p {
            margin: 0 0 20px 0;
            color: #666;
        }

        .confirm-buttons {
            display: flex;
            gap: 10px;
            justify-content: center;
        }

        .confirm-btn {
            padding: 8px 20px;
            border: none;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s ease;
        }

        .confirm-btn.cancel {
            background: #f0f0f0;
            color: #333;
        }

        .confirm-btn.cancel:hover {
            background: #e0e0e0;
        }

        .confirm-btn.delete {
            background: #ff6666;
            color: white;
        }

        .confirm-btn.delete:hover {
            background: #ff4d4d;
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }
    `;
  document.head.appendChild(style);

  // Handle button clicks
  const cancelBtn = confirmDialog.querySelector(".cancel");
  const deleteBtn = confirmDialog.querySelector(".delete");

  cancelBtn.onclick = () => {
    confirmDialog.remove();
  };

  deleteBtn.onclick = () => {
    const row = button.closest("tr");
    const index = row.rowIndex - 1;

    // Add fade out animation
    row.style.animation = "fadeOut 0.3s ease-out";

    // Remove from sales table and summary items after animation
    setTimeout(() => {
      row.remove();

      // Remove from summary items
      const summaryItems = document.getElementById("summaryItems");
      if (summaryItems.children[index]) {
        summaryItems.children[index].remove();
      }

      updateTotals();
      showNotification("Item deleted successfully", "success");
      confirmDialog.remove();
    }, 300);
  };

  // Close dialog when clicking outside
  confirmDialog.onclick = (e) => {
    if (e.target === confirmDialog) {
      confirmDialog.remove();
    }
  };
}

function clearInputFields() {
  document.getElementById("productName").value = "";
  document.getElementById("strength").value = "";
  document.getElementById("quantity").value = "";
  document.getElementById("price").value = "";
}

function updateTotals() {
  const table = document.getElementById("salesTable");
  let totalQty = 0;
  let subTotal = 0;

  for (let i = 1; i < table.rows.length; i++) {
    const row = table.rows[i];
    totalQty += parseInt(row.cells[2].textContent);
    subTotal += parseFloat(row.cells[4].textContent.replace("₱", ""));
  }

  const tax = subTotal * 0.12;
  const discount = subTotal * 0.1;
  const total = subTotal + tax - discount;

  document.getElementById("totalQty").textContent = totalQty;
  document.getElementById("subTotal").textContent = `₱${subTotal.toFixed(2)}`;
  document.getElementById("tax").textContent = `₱${tax.toFixed(2)}`;
  document.getElementById("discount").textContent = `₱${discount.toFixed(2)}`;
  document.getElementById("total").textContent = `₱${total.toFixed(2)}`;
}

function calculateChange() {
  const total = parseFloat(
    document.getElementById("total").textContent.replace("₱", "")
  );
  const cash = parseFloat(document.getElementById("cash").value);
  const change = cash - total;

  document.getElementById("change").textContent = `₱${Math.max(
    0,
    change
  ).toFixed(2)}`;
}

// Add this function for showing notifications
function showNotification(message, type = "success") {
  const notification = document.createElement("div");
  notification.className = `notification ${type}`;
  notification.innerHTML = `
        <div class="notification-content">
            <span class="notification-icon">${
              type === "success" ? "✓" : "⚠"
            }</span>
            <span class="notification-message">${message}</span>
        </div>
    `;
  document.body.appendChild(notification);

  // Trigger animation
  setTimeout(() => notification.classList.add("show"), 100);

  // Remove notification after 3 seconds
  setTimeout(() => {
    notification.classList.remove("show");
    setTimeout(() => notification.remove(), 300);
  }, 3000);
}

function submitOrder() {
  console.log("Starting submitOrder function");
  const table = document.getElementById("salesTable");
  if (table.rows.length <= 1) {
    return;
  }

  const cash = parseFloat(document.getElementById("cash").value) || 0;
  const total = parseFloat(
    document.getElementById("total").textContent.replace("₱", "")
  );

  if (cash < total) {
    return;
  }

  try {
    // Generate order ID
    const orderId = "#" + Math.floor(10000 + Math.random() * 90000);
    const currentDate = new Date().toISOString().split("T")[0];

    // Calculate total items and prepare items list
    let totalItems = 0;
    let itemsList = [];

    // Get all rows except header
    for (let i = 1; i < table.rows.length; i++) {
      const row = table.rows[i];
      const productName = row.cells[0].textContent;
      const strength = row.cells[1].textContent;
      const quantity = parseInt(row.cells[2].textContent);
      const price = parseFloat(row.cells[3].textContent.replace("₱", ""));
      const itemTotal = parseFloat(row.cells[4].textContent.replace("₱", ""));

      totalItems += quantity;
      itemsList.push({
        name: `${productName} ${strength}mg`,
        quantity: quantity,
        price: price,
        total: `₱${itemTotal.toFixed(2)}`,
      });
    }

    // Create transaction object
    const transaction = {
      orderId: orderId,
      date: currentDate,
      totalItems: totalItems,
      total: total,
      items: itemsList,
    };

    // Save to localStorage
    const savedTransactions = JSON.parse(
      localStorage.getItem("transactions") || "[]"
    );
    savedTransactions.unshift(transaction);
    localStorage.setItem("transactions", JSON.stringify(savedTransactions));

    // Add to recent sales table
    const recentSalesTable = document.getElementById("recentSalesTable");
    const row = recentSalesTable.insertRow(0);
    row.dataset.items = JSON.stringify(itemsList);

    row.innerHTML = `
            <td>${orderId}</td>
            <td>${totalItems} items</td>
            <td>${currentDate}</td>
            <td>₱${total.toFixed(2)}</td>
        `;

    // Add click event to show details
    row.style.cursor = "pointer";
    row.onclick = function () {
      showTransactionDetails(this);
    };

    // Clear the transaction
    table.getElementsByTagName("tbody")[0].innerHTML = "";
    document.getElementById("summaryItems").innerHTML = "";
    clearInputFields();
    document.getElementById("cash").value = "0";
    updateTotals();
    calculateChange();

    // Show success message
    showNotification(`Transaction ${orderId} completed successfully!`);

    // Add animation to the new row
    row.style.animation = "highlightRow 2s ease-out";
  } catch (error) {
    console.error("Error in submitOrder:", error);
    showNotification(
      "An error occurred while processing the transaction",
      "error"
    );
  }
}

function showTransactionDetails(row) {
  console.log("Showing transaction details...");
  const items = JSON.parse(row.dataset.items);
  console.log("Transaction items:", items);

  let detailsHtml = `
        <div class="transaction-details">
            <div class="transaction-header">
                <h4>Transaction Details</h4>
                <div class="transaction-info">
                    <p><strong>Order ID:</strong> ${row.cells[0].textContent}</p>
                    <p><strong>Date:</strong> ${row.cells[2].textContent}</p>
                    <p><strong>Total Items:</strong> ${row.cells[1].textContent}</p>
                    <p><strong>Total Amount:</strong> ${row.cells[3].textContent}</p>
                </div>
            </div>
            <div class="items-container">
                <h5>Purchased Items</h5>
                <table class="details-table">
                    <thead>
                        <tr>
                            <th>Product Name</th>
                            <th>Strength</th>
                            <th>Quantity</th>
                            <th>Unit Price</th>
                            <th>Total</th>
                        </tr>
                    </thead>
                    <tbody>
    `;

  items.forEach((item) => {
    const [name, strength] = item.name.split(" ");
    detailsHtml += `
            <tr>
                <td>${name}</td>
                <td>${strength}</td>
                <td>${item.quantity}</td>
                <td>₱${item.price}</td>
                <td>${item.total}</td>
            </tr>
        `;
  });

  detailsHtml += `
                    </tbody>
                </table>
            </div>
        </div>
    `;

  // Show details in a modal
  const detailsDiv = document.createElement("div");
  detailsDiv.innerHTML = detailsHtml;
  detailsDiv.className = "transaction-details-modal";

  // Remove any existing details
  const existingDetails = document.querySelector(".transaction-details-modal");
  if (existingDetails) {
    existingDetails.remove();
  }

  document.body.appendChild(detailsDiv);

  // Add close button
  const closeBtn = document.createElement("button");
  closeBtn.innerHTML = "×";
  closeBtn.className = "close-details";
  closeBtn.onclick = function () {
    detailsDiv.remove();
  };
  detailsDiv.appendChild(closeBtn);
}

// Update the styles for the details modal
const style = document.createElement("style");
style.textContent = `
    .transaction-details-modal {
        position: fixed;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        background: white;
        padding: 30px;
        border-radius: 12px;
        box-shadow: 0 4px 20px rgba(0,0,0,0.15);
        z-index: 1000;
        max-width: 90%;
        max-height: 90vh;
        overflow-y: auto;
        font-family: Arial, sans-serif;
    }
    
    .transaction-header {
        margin-bottom: 25px;
        padding-bottom: 20px;
        border-bottom: 2px solid #f0f0f0;
    }
    
    .transaction-header h4 {
        margin: 0 0 15px 0;
        color: #333;
        font-size: 24px;
    }
    
    .transaction-info {
        display: grid;
        grid-template-columns: repeat(2, 1fr);
        gap: 15px;
    }
    
    .transaction-info p {
        margin: 0;
        color: #666;
        font-size: 14px;
    }
    
    .transaction-info strong {
        color: #333;
        margin-right: 5px;
    }
    
    .items-container {
        margin-top: 20px;
    }
    
    .items-container h5 {
        margin: 0 0 15px 0;
        color: #333;
        font-size: 18px;
    }
    
    .details-table {
        width: 100%;
        border-collapse: collapse;
        margin-top: 10px;
        background: white;
    }
    
    .details-table th {
        background-color: #f8f9fa;
        color: #333;
        font-weight: 600;
        text-align: left;
        padding: 12px 15px;
        border-bottom: 2px solid #dee2e6;
    }
    
    .details-table td {
        padding: 12px 15px;
        border-bottom: 1px solid #dee2e6;
        color: #666;
    }
    
    .details-table tr:hover {
        background-color: #f8f9fa;
    }
    
    .close-details {
        position: absolute;
        top: 15px;
        right: 15px;
        border: none;
        background: none;
        font-size: 24px;
        cursor: pointer;
        color: #666;
        width: 30px;
        height: 30px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 50%;
        transition: all 0.2s ease;
    }
    
    .close-details:hover {
        background-color: #f0f0f0;
        color: #333;
    }

    /* Scrollbar styling */
    .transaction-details-modal::-webkit-scrollbar {
        width: 8px;
    }

    .transaction-details-modal::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 4px;
    }

    .transaction-details-modal::-webkit-scrollbar-thumb {
        background: #888;
        border-radius: 4px;
    }

    .transaction-details-modal::-webkit-scrollbar-thumb:hover {
        background: #666;
    }

    @keyframes highlightRow {
        0% { background-color: #e8f5e9; }
        100% { background-color: transparent; }
    }

    .notification {
        position: fixed;
        top: 20px;
        right: 20px;
        padding: 15px 25px;
        border-radius: 8px;
        background: white;
        box-shadow: 0 4px 12px rgba(0,0,0,0.15);
        transform: translateX(120%);
        transition: transform 0.3s ease-out;
        z-index: 1000;
    }

    .notification.show {
        transform: translateX(0);
    }

    .notification.success {
        border-left: 4px solid #4caf50;
    }

    .notification.error {
        border-left: 4px solid #f44336;
    }

    .notification-content {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .notification-icon {
        font-size: 20px;
        color: #4caf50;
    }

    .notification.error .notification-icon {
        color: #f44336;
    }

    .notification-message {
        color: #333;
        font-size: 14px;
    }

    /* Responsive styles */
    @media (max-width: 768px) {
        .transaction-details-modal {
            width: 95%;
            padding: 20px;
        }

        .transaction-info {
            grid-template-columns: 1fr;
        }

        .details-table {
            font-size: 14px;
        }

        .details-table th,
        .details-table td {
            padding: 8px;
        }

        .notification {
            width: 90%;
            right: 5%;
            left: 5%;
        }
    }

    @keyframes fadeIn {
        from { opacity: 0; transform: translateY(-10px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .item-entry {
        animation: fadeIn 0.3s ease-out;
        padding: 10px;
        border-bottom: 1px solid #eee;
        transition: all 0.2s ease;
    }

    .item-entry:hover {
        background-color: #f8f9fa;
    }

    .item-name {
        font-weight: 500;
        color: #333;
        margin-bottom: 5px;
    }

    .item-details {
        display: flex;
        justify-content: space-between;
        color: #666;
        font-size: 0.9em;
    }

    .quantity {
        color: #666;
    }

    .total {
        font-weight: 500;
        color: #2e7d32;
    }

    /* Responsive styles for items */
    @media (max-width: 768px) {
        .item-entry {
            padding: 8px;
        }

        .item-name {
            font-size: 0.9em;
        }

        .item-details {
            font-size: 0.8em;
        }
    }

    @keyframes fadeOut {
        from { opacity: 1; transform: translateX(0); }
        to { opacity: 0; transform: translateX(-20px); }
    }
`;
document.head.appendChild(style);

document.addEventListener("DOMContentLoaded", function () {
  const submitBtn = document.querySelector(".submit-btn");
  if (submitBtn) {
    submitBtn.addEventListener("click", function (e) {
      e.preventDefault();
      console.log("Submit button clicked");
      submitOrder();
    });
  }
});

function toggleMaximize(element) {
  const isEnlarged = element.classList.toggle("enlarged");
  const btn = element.querySelector(".maximize-btn");

  // Update button icon and title
  if (isEnlarged) {
    btn.innerHTML =
      '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 3v3a2 2 0 0 1-2 2H3m18 0h-3a2 2 0 0 1-2-2V3m0 18v-3a2 2 0 0 1 2-2h3M3 16h3a2 2 0 0 1 2 2v3"/></svg>';
    btn.title = "Shrink";
  } else {
    btn.innerHTML =
      '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M15 3h6v6M9 21H3v-6M21 3l-7 7M3 21l7-7"/></svg>';
    btn.title = "Enlarge";
  }

  // Toggle body scroll lock
  if (isEnlarged) {
    document.body.style.overflow = "hidden";

    // Add a semi-transparent overlay
    const overlay = document.createElement("div");
    overlay.className = "enlarge-overlay";
    document.body.appendChild(overlay);

    // Fade in the overlay
    setTimeout(() => overlay.classList.add("active"), 10);
  } else {
    // Remove the overlay with fade out
    const overlay = document.querySelector(".enlarge-overlay");
    if (overlay) {
      overlay.classList.remove("active");
      setTimeout(() => {
        overlay.remove();
        document.body.style.overflow = "";
      }, 300);
    }
  }

  // Force a reflow to ensure smooth transition
  element.offsetHeight;
}

// Add styles for the enlarge overlay and button animations
const enlargeStyle = document.createElement("style");
enlargeStyle.textContent = `
  .enlarge-overlay {
    position: fixed;
    top: 0;
    left: 0;
    right: 0;
    bottom: 0;
    background: rgba(0, 0, 0, 0.5);
    opacity: 0;
    transition: opacity 0.3s ease;
    z-index: 9998;
    backdrop-filter: blur(2px);
  }
  
  .enlarge-overlay.active {
    opacity: 1;
  }
  
  .maximize-btn svg {
    transition: transform 0.2s ease;
  }
  
  .maximize-btn:hover svg {
    transform: scale(1.1);
  }
  
  .enlarged .maximize-btn svg {
    transform: rotate(180deg);
  }
  
  .enlarged .maximize-btn:hover svg {
    transform: rotate(180deg) scale(1.1);
  }
  
  @keyframes enlargeIn {
    from {
      opacity: 0;
      transform: translate(-50%, -50%) scale(0.9);
    }
    to {
      opacity: 1;
      transform: translate(-50%, -50%) scale(1);
    }
  }
  
  .enlarged {
    animation: enlargeIn 0.3s cubic-bezier(0.4, 0, 0.2, 1);
  }
`;
document.head.appendChild(enlargeStyle);
