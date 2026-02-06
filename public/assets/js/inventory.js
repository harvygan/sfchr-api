document.addEventListener("DOMContentLoaded", function () {
  // DOM Elements
  const table = document.querySelector(".inventory-table");
  const searchInput = document.getElementById("searchInput");
  const categoryFilter = document.getElementById("categoryFilter");
  const statusFilter = document.getElementById("statusFilter");
  const addProductBtn = document.getElementById("addProductBtn");
  const exportBtn = document.getElementById("exportBtn");
  const modal = document.getElementById("productModal");
  const closeModalBtn = document.getElementById("closeModal");
  const productForm = document.getElementById("productForm");
  const cancelBtn = document.getElementById("cancelBtn");

  // Event Listeners
  searchInput?.addEventListener("input", applyFilters);
  categoryFilter?.addEventListener("change", applyFilters);
  statusFilter?.addEventListener("change", applyFilters);
  addProductBtn?.addEventListener("click", openModal);
  closeModalBtn?.addEventListener("click", closeModal);
  cancelBtn?.addEventListener("click", closeModal);
  exportBtn?.addEventListener("click", exportToExcel);
  productForm?.addEventListener("submit", handleFormSubmit);

  // Add click event listeners to all edit and delete buttons
  document.querySelectorAll(".edit-btn").forEach((btn) => {
    btn.addEventListener("click", handleEdit);
  });

  document.querySelectorAll(".delete-btn").forEach((btn) => {
    btn.addEventListener("click", handleDelete);
  });

  // Filter functionality
  function applyFilters() {
    const searchTerm = searchInput.value.toLowerCase();
    const selectedCategory = categoryFilter.value;
    const selectedStatus = statusFilter.value;

    const rows = table.querySelectorAll("tbody tr");

    rows.forEach((row) => {
      const productName = row.cells[1].textContent.toLowerCase();
      const category = row.cells[2].textContent;
      const status = row.querySelector(".status").textContent;

      const matchesSearch = productName.includes(searchTerm);
      const matchesCategory =
        selectedCategory === "all" || category === selectedCategory;
      const matchesStatus =
        selectedStatus === "all" || status === selectedStatus;

      if (matchesSearch && matchesCategory && matchesStatus) {
        row.style.display = "";
      } else {
        row.style.display = "none";
      }
    });

    updateStats();
  }

  // Update statistics
  function updateStats() {
    const visibleRows = Array.from(table.querySelectorAll("tbody tr")).filter(
      (row) => row.style.display !== "none"
    );

    let totalProducts = visibleRows.length;
    let totalValue = 0;
    let lowStockCount = 0;
    let outOfStockCount = 0;

    visibleRows.forEach((row) => {
      const stock = parseInt(row.cells[3].textContent);
      const price = parseFloat(
        row.cells[4].textContent.replace("₱", "").replace(",", "")
      );
      const status = row.querySelector(".status").textContent;

      totalValue += stock * price;
      if (status === "Low Stock") lowStockCount++;
      if (status === "Out of Stock") outOfStockCount++;
    });

    // Update stats cards
    document.querySelector(".card:nth-child(1) h3").textContent = totalProducts;
    document.querySelector(
      ".card:nth-child(2) h3"
    ).textContent = `₱${totalValue.toLocaleString()}`;
    document.querySelector(".card:nth-child(3) h3").textContent = lowStockCount;
    document.querySelector(".card:nth-child(4) h3").textContent =
      outOfStockCount;
  }

  // Modal Functions
  function openModal(isEdit = false, productData = null) {
    modal.classList.add("active");
    if (isEdit && productData) {
      // Fill form with product data
      document.getElementById("productName").value = productData.name;
      document.getElementById("category").value = productData.category;
      document.getElementById("stock").value = productData.stock;
      document.getElementById("price").value = productData.price;
      document.getElementById("reorderPoint").value = productData.reorderPoint;
      document.getElementById("productId").value = productData.id;
      document.querySelector(".modal-header h3").textContent = "Edit Product";
    } else {
      productForm.reset();
      document.querySelector(".modal-header h3").textContent =
        "Add New Product";
    }
  }

  function closeModal() {
    modal.classList.remove("active");
    productForm.reset();
  }

  // Form Submit Handler
  async function handleFormSubmit(e) {
    e.preventDefault();
    const formData = new FormData(productForm);
    const productData = Object.fromEntries(formData.entries());

    try {
      // Here you would typically make an API call to save the data
      console.log("Saving product:", productData);

      // Simulate API call
      await new Promise((resolve) => setTimeout(resolve, 500));

      // Close modal and refresh table
      closeModal();
      // You would typically refresh the table data here

      // Show success message
      alert("Product saved successfully!");
    } catch (error) {
      console.error("Error saving product:", error);
      alert("Error saving product. Please try again.");
    }
  }

  // Edit Button Handler
  function handleEdit(e) {
    const row = e.target.closest("tr");
    const productData = {
      id: row.cells[0].textContent,
      name: row.cells[1].textContent,
      category: row.cells[2].textContent,
      stock: row.cells[3].textContent,
      price: row.cells[4].textContent.replace("₱", ""),
      reorderPoint: "10", // You would typically get this from your data
    };
    openModal(true, productData);
  }

  // Delete Button Handler
  function handleDelete(e) {
    if (confirm("Are you sure you want to delete this product?")) {
      const row = e.target.closest("tr");
      // Here you would typically make an API call to delete the product
      console.log("Deleting product:", row.cells[0].textContent);
      row.remove();
      updateStats();
    }
  }

  // Export to Excel
  function exportToExcel() {
    const rows = table.querySelectorAll('tr:not([style*="display: none"])');
    let csv = [];

    for (const row of rows) {
      const cells = row.querySelectorAll("th, td");
      const rowData = Array.from(cells).map((cell) => {
        // Remove any HTML tags and escape quotes
        const text = cell.textContent.replace(/"/g, '""').trim();
        return `"${text}"`;
      });
      csv.push(rowData.join(","));
    }

    const csvContent = csv.join("\n");
    const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
    const link = document.createElement("a");
    const url = URL.createObjectURL(blob);

    link.setAttribute("href", url);
    link.setAttribute("download", "inventory_report.csv");
    link.style.visibility = "hidden";

    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  }

  // Initialize stats on page load
  updateStats();
});
