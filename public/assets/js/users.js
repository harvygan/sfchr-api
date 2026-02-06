document.addEventListener("DOMContentLoaded", function () {
  // DOM Elements
  const modal = document.getElementById("userModal");
  const addUserBtn = document.getElementById("addUserBtn");
  const closeModalBtn = document.getElementById("closeModal");
  const cancelBtn = document.getElementById("cancelBtn");
  const userForm = document.getElementById("userForm");
  const userSearch = document.getElementById("userSearch");
  const roleFilter = document.getElementById("roleFilter");
  const statusFilter = document.getElementById("statusFilter");
  const exportBtn = document.getElementById("exportUsersBtn");
  const table = document.querySelector(".users-table");

  // Event Listeners
  addUserBtn?.addEventListener("click", () => openModal());
  closeModalBtn?.addEventListener("click", closeModal);
  cancelBtn?.addEventListener("click", closeModal);
  exportBtn?.addEventListener("click", exportToCSV);
  userForm?.addEventListener("submit", handleFormSubmit);
  userSearch?.addEventListener("input", applyFilters);
  roleFilter?.addEventListener("change", applyFilters);
  statusFilter?.addEventListener("change", applyFilters);

  // Add click event listeners to all edit and delete buttons
  document.querySelectorAll(".edit-btn").forEach((btn) => {
    btn.addEventListener("click", handleEdit);
  });

  document.querySelectorAll(".delete-btn").forEach((btn) => {
    btn.addEventListener("click", handleDelete);
  });

  function openModal(isEdit = false, userData = null) {
    modal.classList.add("active");
    if (isEdit && userData) {
      // Fill form with user data
      document.getElementById("userName").value = userData.name;
      document.getElementById("userEmail").value = userData.email;
      document.getElementById("userRole").value = userData.role.toLowerCase();
      document.getElementById("userDepartment").value = userData.department;
      document.getElementById("userStatus").value =
        userData.status.toLowerCase();
      document.getElementById("userId").value = userData.id;
      document.querySelector(".modal-header h3").textContent = "Edit User";
    } else {
      userForm.reset();
      document.querySelector(".modal-header h3").textContent = "Add New User";
    }
  }

  function closeModal() {
    modal.classList.remove("active");
    userForm.reset();
  }

  // Close modal when clicking outside
  modal.addEventListener("click", function (e) {
    if (e.target === modal) {
      closeModal();
    }
  });

  // Form Submit Handler
  async function handleFormSubmit(e) {
    e.preventDefault();
    const formData = new FormData(userForm);
    const userData = Object.fromEntries(formData.entries());

    try {
      // Here you would typically make an API call to save the data
      console.log("Saving user:", userData);

      // Simulate API call
      await new Promise((resolve) => setTimeout(resolve, 500));

      // Add or update user in table
      if (userData.userId) {
        updateUserInTable(userData);
      } else {
        addUserToTable(userData);
      }

      // Close modal
      closeModal();

      // Show success message
      alert("User saved successfully!");
    } catch (error) {
      console.error("Error saving user:", error);
      alert("Error saving user. Please try again.");
    }
  }

  // Edit Button Handler
  function handleEdit(e) {
    const row = e.target.closest("tr");
    const userData = {
      id: row.cells[0].textContent,
      name: row.cells[1].textContent,
      email: row.cells[2].textContent,
      role: row.cells[3].textContent,
      department: row.cells[4].textContent,
      status: row.querySelector(".status").textContent,
    };
    openModal(true, userData);
  }

  // Delete Button Handler
  function handleDelete(e) {
    if (confirm("Are you sure you want to delete this user?")) {
      const row = e.target.closest("tr");
      // Here you would typically make an API call to delete the user
      console.log("Deleting user:", row.cells[0].textContent);
      row.remove();
      updateStats();
    }
  }

  // Filter functionality
  function applyFilters() {
    const searchTerm = userSearch.value.toLowerCase();
    const selectedRole = roleFilter.value;
    const selectedStatus = statusFilter.value;

    const rows = table.querySelectorAll("tbody tr");

    rows.forEach((row) => {
      const name = row.cells[1].textContent.toLowerCase();
      const email = row.cells[2].textContent.toLowerCase();
      const role = row.cells[3].textContent.toLowerCase();
      const status = row.querySelector(".status").textContent.toLowerCase();

      const matchesSearch =
        name.includes(searchTerm) || email.includes(searchTerm);
      const matchesRole =
        selectedRole === "all" || role === selectedRole.toLowerCase();
      const matchesStatus =
        selectedStatus === "all" || status === selectedStatus.toLowerCase();

      if (matchesSearch && matchesRole && matchesStatus) {
        row.style.display = "";
      } else {
        row.style.display = "none";
      }
    });

    updateStats();
  }

  // Update statistics
  function updateStats() {
    const rows = Array.from(table.querySelectorAll("tbody tr")).filter(
      (row) => row.style.display !== "none"
    );

    let totalUsers = rows.length;
    let activeUsers = 0;
    let inactiveUsers = 0;
    let newUsers = 0;

    rows.forEach((row) => {
      const status = row.querySelector(".status").textContent;
      const lastLogin = new Date(row.cells[6].textContent);
      const isNew = new Date() - lastLogin < 7 * 24 * 60 * 60 * 1000; // 7 days

      if (status === "Active") activeUsers++;
      if (status === "Inactive") inactiveUsers++;
      if (isNew) newUsers++;
    });

    // Update stats cards
    const stats = [
      {
        value: totalUsers,
        trend: totalUsers > prevStats?.totalUsers ? "up" : "down",
      },
      {
        value: activeUsers,
        trend: activeUsers > prevStats?.activeUsers ? "up" : "down",
      },
      {
        value: inactiveUsers,
        trend: inactiveUsers < prevStats?.inactiveUsers ? "up" : "down",
      },
      {
        value: newUsers,
        trend: newUsers > prevStats?.newUsers ? "up" : "down",
      },
    ];

    // Update stats cards with trends
    stats.forEach((stat, index) => {
      const card = document.querySelector(`.card:nth-child(${index + 1}) h3`);
      card.innerHTML = `${stat.value} <span class="${stat.trend}">↑</span>`;
    });

    // Store current stats for next comparison
    prevStats = { totalUsers, activeUsers, inactiveUsers, newUsers };
  }

  // Store previous stats for trend comparison
  let prevStats = null;

  // Function to add new user to table
  function addUserToTable(userData) {
    const tbody = table.querySelector("tbody");
    const newRow = document.createElement("tr");

    // Generate a new user ID
    const userId =
      userData.userId ||
      "USR" + (tbody.children.length + 1).toString().padStart(3, "0");

    newRow.innerHTML = `
      <td>${userId}</td>
      <td>${userData.userName}</td>
      <td>${userData.userEmail}</td>
      <td>${userData.userRole}</td>
      <td>${userData.userDepartment}</td>
      <td><span class="status ${userData.userStatus}">${
      userData.userStatus
    }</span></td>
      <td>${new Date().toLocaleString()}</td>
      <td class="action-cell">
        <button class="edit-btn" title="Edit">✏️</button>
        <button class="delete-btn" title="Delete">🗑️</button>
      </td>
    `;

    // Add event listeners to new buttons
    newRow.querySelector(".edit-btn").addEventListener("click", handleEdit);
    newRow.querySelector(".delete-btn").addEventListener("click", handleDelete);

    // Add the new row to the table
    tbody.appendChild(newRow);
    updateStats();
  }

  // Function to update existing user in table
  function updateUserInTable(userData) {
    const rows = table.querySelectorAll("tbody tr");
    const row = Array.from(rows).find(
      (row) => row.cells[0].textContent === userData.userId
    );

    if (row) {
      row.cells[1].textContent = userData.userName;
      row.cells[2].textContent = userData.userEmail;
      row.cells[3].textContent = userData.userRole;
      row.cells[4].textContent = userData.userDepartment;
      row.querySelector(".status").className = `status ${userData.userStatus}`;
      row.querySelector(".status").textContent = userData.userStatus;
      updateStats();
    }
  }

  // Export to CSV function
  function exportToCSV() {
    const rows = table.querySelectorAll('tr:not([style*="display: none"])');
    let csv = [];

    // Get headers
    const headers = Array.from(rows[0].querySelectorAll("th"))
      .slice(0, -1) // Remove Actions column
      .map((th) => `"${th.textContent}"`)
      .join(",");
    csv.push(headers);

    // Get data rows
    for (let i = 1; i < rows.length; i++) {
      const row = rows[i];
      const rowData = Array.from(row.querySelectorAll("td"))
        .slice(0, -1) // Remove Actions column
        .map((cell) => {
          if (cell.querySelector(".status")) {
            return `"${cell.querySelector(".status").textContent}"`;
          }
          return `"${cell.textContent.trim()}"`;
        })
        .join(",");
      csv.push(rowData);
    }

    // Create and trigger download
    const csvContent = csv.join("\n");
    const blob = new Blob([csvContent], { type: "text/csv;charset=utf-8;" });
    const link = document.createElement("a");
    const url = URL.createObjectURL(blob);

    link.setAttribute("href", url);
    link.setAttribute(
      "download",
      `user_report_${new Date().toISOString().split("T")[0]}.csv`
    );
    link.style.visibility = "hidden";

    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
  }

  // Initialize stats on page load
  updateStats();
});
