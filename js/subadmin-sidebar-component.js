// subadmin-sidebar.js
class SubAdminSidebar {
  constructor() {
    this.sidebarHTML = `
      <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <!-- Sidebar Brand -->
        <div class="sidebar-brand">
          <a href="./index.html" class="brand-link">
            <img src="/assets/img/AdminLTELogo.png" alt="Logo" class="brand-image opacity-75 shadow" />
            <span class="brand-text fw-light">Amena: Sub-Admin</span>
          </a>
        </div>

        <!-- Sidebar Wrapper -->
        <div class="sidebar-wrapper">
          <nav class="mt-2">
            <ul class="nav sidebar-menu flex-column" data-lte-toggle="treeview" role="navigation" aria-label="Main navigation" data-accordion="false">
              
              <!-- Overview -->
              <li class="nav-item menu-open">
                <a href="./index.html" class="nav-link">
                  <i class="nav-icon bi bi-speedometer"></i>
                  <p>Overview</p>
                </a>
              </li>

              <!-- Agents Management -->
              <li class="nav-item">
                <a href="subadmins-agents.html" class="nav-link">
                  <i class="nav-icon bi bi-person-badge"></i>
                  <p>Agents</p>
                </a>
              </li>

           

              <!-- Hospitality Services -->
              <li class="nav-item">
                <a href="subadmins-services.html" class="nav-link">
                  <i class="nav-icon bi bi-building"></i>
                  <p>Hospitality Services</p>
                </a>
              </li>

              <!-- Business Owners -->
              <li class="nav-item">
                <a href="subadmins-business-owners.html" class="nav-link">
                  <i class="nav-icon bi bi-people"></i>
                  <p>Business Owners</p>
                </a>
              </li>


              <!-- Bookings and Payments -->
              <li class="nav-item">
                <a href="subadmins-booking-payments.html" class="nav-link">
                <i class="bi bi-credit-card"></i>
                  <p>Bookings & Payments</p>
                </a>
              </li>

              <!-- Communication -->
              <li class="nav-item">
                <a href="subadmins-communication.html" class="nav-link">
                  <i class="nav-icon bi bi-envelope"></i>
                  <p>Send SMS & Email</p>
                </a>
              </li>

              <!-- Reports -->
              <li class="nav-item">
                <a href="subadmins-reports.html" class="nav-link">
                  <i class="nav-icon bi bi-bar-chart"></i>
                  <p>Reports & Analytics</p>
                </a>
              </li>


              <!-- Logout -->
              <li class="nav-item mt-4">
                <a href="#logout" class="nav-link text-danger" id="logout-btn">
                  <i class="nav-icon bi bi-box-arrow-right"></i>
                  <p>Logout</p>
                </a>
              </li>

            </ul>
          </nav>
        </div>
      </aside>
    `;
  }

  inject(targetSelector = ".app-wrapper") {
    const targetElement = document.querySelector(targetSelector);
    if (!targetElement) return;

    const header = targetElement.querySelector(".app-header");
    if (header) {
      header.insertAdjacentHTML("afterend", this.sidebarHTML);
    } else {
      targetElement.insertAdjacentHTML("afterbegin", this.sidebarHTML);
    }

    this.setActiveMenuItem();
  }

  setActiveMenuItem() {
    const currentPage =
      window.location.pathname.split("/").pop() || "index.html";
    document.querySelectorAll(".sidebar-menu .nav-link").forEach((link) => {
      const href = link.getAttribute("href");
      if (href === currentPage || href === `./${currentPage}`) {
        link.classList.add("active");
        const parentItem = link.closest(".nav-treeview")?.closest(".nav-item");
        if (parentItem) {
          parentItem.classList.add("menu-open");
          parentItem.querySelector(".nav-link").classList.add("active");
        }
      }
    });
  }
}

// Auto-init
document.addEventListener("DOMContentLoaded", () => {
  if (!document.querySelector(".app-sidebar")) {
    new SubAdminSidebar().inject();
  }
});
