// sidebar-component.js
class SidebarComponent {
  constructor() {
    this.sidebarHTML = `
      <aside class="app-sidebar bg-body-secondary shadow" data-bs-theme="dark">
        <!--begin::Sidebar Brand-->
        <div class="sidebar-brand">
          <!--begin::Brand Link-->
          <a href="./index.html" class="brand-link">
            <!--begin::Brand Text-->
            <span class="brand-text fw-light"
              >Amena: Hospitality <br />Rating</span
            >
            <!--end::Brand Text-->
          </a>
          <!--end::Brand Link-->
        </div>
        <!--end::Sidebar Brand-->
        <!--begin::Sidebar Wrapper-->
        <div class="sidebar-wrapper">
          <nav class="mt-2">
            <!--begin::Sidebar Menu-->
            <ul


            
              class="nav sidebar-menu flex-column"
              data-lte-toggle="treeview"
              role="navigation"
              aria-label="Main navigation"
              data-accordion="false"
              id="navigation"
            >
              <!-- Overview -->
              <li class="nav-item menu-open">
                <a href="./index.html" class="nav-link" data-route="overview">
                  <i class="nav-icon bi bi-speedometer"></i>
                  <p>Overview</p>
                </a>
              </li>

              <!-- User management -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-people-fill"></i>
                  <p>
                    User Management
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- Role Management-->
                  <li class="nav-item">
                    <a href="role.html" class="nav-link">
                      <i class="nav-icon bi bi-person-gear"></i>
                      <p>Role Management</p>
                    </a>
                  </li>
                     <!-- Sub-Admins -->
                  <li class="nav-item">
                    <a href="subadmins.html" class="nav-link">
                      <i class="nav-icon bi bi-person-check"></i>
                      <p>Sub-Admins</p>
                    </a>
                  </li>
                  <!-- Agents -->
                  <li class="nav-item">
                    <a href="agents.html" class="nav-link">
                      <i class="nav-icon bi bi-person-badge"></i>
                      <p>Agents</p>
                    </a>
                  </li>
                </ul>
              </li>
              <!--State management-->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-geo-alt"></i>
                  <p>
                    State Management
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- States -->
                  <li class="nav-item">
                    <a href="states.html" class="nav-link">
                      <i class="nav-icon bi bi-map"></i>
                      <p>States</p>
                    </a>
                  </li>
                  <!-- LGAs -->
                  <li class="nav-item">
                    <a href="lga.html" class="nav-link">
                      <i class="nav-icon bi bi-buildings"></i>
                      <p>LGAs</p>
                    </a>
                  </li>
                </ul>
              </li>

              <!--Business Owner management-->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-briefcase"></i>
                  <p>
                    Business Owner Management
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- All Business Owners -->
                  <li class="nav-item">
                    <a href="all-business-owners.html" class="nav-link">
                      <i class="nav-icon bi bi-people"></i>
                      <p>All Business Owners</p>
                    </a>
                  </li>
                  <!-- Commission Reports -->
                  <li class="nav-item">
                    <a href="commission-workflow.html" class="nav-link">
                      <i class="nav-icon bi bi-graph-up"></i>
                      <p>Commission Reports</p>
                    </a>
                  </li>
                  <!-- Communication -->
                  <li class="nav-item">
                    <a href="communication.html" class="nav-link">
                      <i class="nav-icon bi bi-chat-dots"></i>
                      <p>Send SMS & Email</p>
                    </a>
                  </li>
                </ul>
              </li>

              <!-- Hospitality Services  -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-building"></i>
                  <p>
                    Hospitality Services
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- All Services -->
                  <li class="nav-item">
                    <a href="all-services.html" class="nav-link">
                      <i class="nav-icon bi bi-list-ul"></i>
                      <p>All Services</p>
                    </a>
                  </li>
               
                  <!-- Service Categories -->
                  <li class="nav-item">
                    <a href="service-categories.html" class="nav-link">
                      <i class="nav-icon bi bi-tags"></i>
                      <p>Service Categories</p>
                    </a>
                  </li>
                  <!-- Facility Management -->
                  <li class="nav-item">
                    <a href="facility-feature-mgt.html" class="nav-link">
                      <i class="nav-icon bi bi-house-gear"></i>
                      <p>Facility Management</p>
                    </a>
                  </li>
                </ul>
              </li>

              <!-- State Admin Start -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-person-badge"></i>
                  <p>
                   State Admins
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- Dashboard -->
                  <li class="nav-item">
                    <a href="State-admin/index.html" class="nav-link">
                      <i class="nav-icon bi bi-speedometer2"></i>
                      <p>Dashboard</p>
                    </a>
                  </li>
                
                  <!--Agents Management-->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-agents.html" class="nav-link">
                      <i class="nav-icon bi bi-people"></i>
                      <p>Agents Management</p>
                    </a>
                  </li>
                  <!-- Rating Fee Payment Management -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-booking-payments.html" class="nav-link">
                      <i class="nav-icon bi bi-credit-card"></i>
                      <p>Rating Fee Payment</p>
                    </a>
                  </li>

                    <!-- Business Owner Management -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-business-owners.html" class="nav-link">
                      <i class="nav-icon bi bi-buildings"></i>
                      <p>Business Management</p>
                    </a>
                  </li>

                    <!-- Communication Management -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-communication.html" class="nav-link">
                      <i class="nav-icon bi bi-chat-left-text"></i>
                      <p>Communication Management</p>
                    </a>
                  </li>

                    <!-- Hospitality Industries -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-hospitality-categories.html" class="nav-link">
                      <i class="nav-icon bi bi-house-door"></i>
                      <p>Hospitality Industries</p>
                    </a>
                  </li>
                
                    <!-- Business Management -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-services.html" class="nav-link">
                      <i class="nav-icon bi bi-gear"></i>
                      <p>Business Management</p>
                    </a>
                  </li>


                    <!-- Reports & Analytics -->
                  <li class="nav-item">
                    <a href="State-admin/subadmins-reports.html" class="nav-link">
                      <i class="nav-icon bi bi-graph-up"></i>
                      <p>Reports & Analytics</p>
                    </a>
                  </li>
                </ul>
              </li>
              <!-- State Admin End -->

              <!-- Rating and Classification  -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-star"></i>
                  <p>
                  Rating & Classification
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- Manage Rating Plans -->
                  <li class="nav-item">
                    <a href="manage-rating-plan.html" class="nav-link">
                      <i class="nav-icon bi bi-stars"></i>
                      <p>Manage Rating Plans</p>
                    </a>
                  </li>
                  <!-- Questionnaires -->
                  <li class="nav-item">
                    <a href="questionnaire-categories.html" class="nav-link">
                      <i class="nav-icon bi bi-clipboard-check"></i>
                      <p>Questionnaires</p>
                    </a>
                  </li>
                  <!-- Override Ratings -->
                  <li class="nav-item">
                    <a href="override-ratings.html" class="nav-link">
                      <i class="nav-icon bi bi-pencil-square"></i>
                      <p>Override Ratings</p>
                    </a>
                  </li>
                  <!-- Rating History -->
                  <li class="nav-item">
                    <a href="rating-history-logs.html" class="nav-link">
                      <i class="nav-icon bi bi-clock-history"></i>
                      <p>Rating History</p>
                    </a>
                  </li>
                </ul>
              </li>

               <!-- Application Charges -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-currency-dollar"></i>
                  <p>
                    Application & Charges
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <!-- Service Charges -->
                  <li class="nav-item">
                    <a href="service-charges.html" class="nav-link">
                      <i class="nav-icon bi bi-cash-coin"></i>
                      <p>Service Charges</p>
                    </a>
                  </li>
            
                  <!-- Payment Settings -->
                  <li class="nav-item">
                    <a href="payment-settings.html" class="nav-link">
                      <i class="nav-icon bi bi-wallet2"></i>
                      <p>Payment Settings</p>
                    </a>
                  </li>
                </ul>
              </li>

             
                <!-- Services and Payments -->
              <li class="nav-item">
                <a
                  href="services-payments.html"
                  class="nav-link"
                  data-route="hierarchy"
                >
                  <i class="nav-icon bi bi-credit-card-2-front"></i>
                  <p>Services & Payments</p>
                </a>
              </li>

              <!-- Reports & Analytics -->
              <li class="nav-item">
                <a
                  href="reports-analytics.html"
                  class="nav-link"
                  data-route="hierarchy"
                >
                 <i class="nav-icon bi bi-bar-chart-line"></i>
                  <p>Reports & Analytics</p>
                </a>
              </li>


              <!-- Notifications -->
              <li class="nav-item">
                <a
                  href="notifications.html"
                  class="nav-link"
                  data-route="hierarchy"
                >
                  <i class="nav-icon bi bi-bell"></i>
                  <p>Notifications</p>
                </a>
              </li>

               <!-- Support And Ticket -->
              <li class="nav-item">
                <a
                  href="notifications.html"
                  class="nav-link"
                  data-route="hierarchy"
                >
                  <i class="nav-icon bi bi-bell"></i>
                  <p>Support</p>
                </a>
              </li>
              
              <!-- System Settings -->
              <li class="nav-item">
                <a href="#" class="nav-link">
                  <i class="nav-icon bi bi-gear"></i>
                  <p>
                    System Settings
                    <i class="nav-arrow bi bi-chevron-right"></i>
                  </p>
                </a>
                <ul class="nav nav-treeview">
                  <li class="nav-item">
                    <a href="account-settings.html" class="nav-link">
                      <i class="nav-icon bi bi-person-circle"></i>
                      <p>Business Settings</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="notifications-settings.html" class="nav-link">
                      <i class="nav-icon bi bi-bell"></i>
                      <p>Notification Settings</p>
                    </a>
                  </li>
                
                  <li class="nav-item">
                    <a href="api-configuration.html" class="nav-link">
                      <i class="nav-icon bi bi-plug"></i>
                      <p>API Configuration</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="app-settings.html" class="nav-link">
                      <i class="nav-icon bi bi-sliders"></i>
                      <p>App Settings</p>
                    </a>
                  </li>
                  <li class="nav-item">
                    <a href="policy-page.html" class="nav-link">
                      <i class="nav-icon bi bi-file-text"></i>
                      <p>Policy Pages</p>
                    </a>
                  </li>
                </ul>
              </li>

              <!-- Logout -->
              <li class="nav-item mt-4">
                <a href="#logout" class="nav-link text-danger" id="logout-btn">
                  <i class="nav-icon bi bi-box-arrow-right"></i>
                  <p>Logout</p>
                </a>
              </li>
            </ul>
            <!--end::Sidebar Menu-->
          </nav>
        </div>
        <!--end::Sidebar Wrapper-->
      </aside>
    `;
  }

  // Method to inject sidebar into a page
  inject(targetSelector = ".app-wrapper") {
    const targetElement = document.querySelector(targetSelector);
    if (!targetElement) {
      console.error("Target element not found:", targetSelector);
      return;
    }

    // Find the header element (assuming it comes before sidebar)
    const header = targetElement.querySelector(".app-header");
    if (header) {
      // Insert sidebar after header
      header.insertAdjacentHTML("afterend", this.sidebarHTML);
    } else {
      // Insert as first child if no header found
      targetElement.insertAdjacentHTML("afterbegin", this.sidebarHTML);
    }

    // Wait for DOM to be ready before initializing
    this.observeSidebar();
  }

  // Method to observe and wait for sidebar to be in DOM
  observeSidebar() {
    const sidebarWrapper = document.querySelector(".app-sidebar");
    if (sidebarWrapper) {
      // Sidebar exists, initialize immediately
      this.initializeSidebar();
    } else {
      // Watch for sidebar being added to DOM
      const observer = new MutationObserver((mutations, obs) => {
        const sidebar = document.querySelector(".app-sidebar");
        if (sidebar) {
          this.initializeSidebar();
          obs.disconnect(); // stop observing once initialized
        }
      });
      observer.observe(document.body, { childList: true, subtree: true });
    }
  }

  // Method to initialize sidebar functionality
  initializeSidebar() {
    this.fixImagePaths();
    this.initializeScrollbars();
    this.setActiveMenuItem();
    this.initializeDropdowns();
  }

  // Enhanced dropdown functionality with better state management
  initializeDropdowns() {
    const navItems = document.querySelectorAll(
      ".sidebar-menu .nav-item > .nav-link"
    );

    navItems.forEach((link) => {
      link.addEventListener("click", (e) => {
        const parentItem = link.parentElement;
        const subMenu = parentItem.querySelector(".nav-treeview");

        if (subMenu) {
          e.preventDefault(); // stop redirect for #

          // Close other open menus (accordion style)
          const openMenus =
            parentItem.parentElement.querySelectorAll(".menu-open");
          openMenus.forEach((menu) => {
            if (menu !== parentItem) {
              menu.classList.remove("menu-open");
              const otherSub = menu.querySelector(".nav-treeview");
              if (otherSub) otherSub.style.display = "none"; // hide submenu
              // Remove active state from closed menu links
              menu.querySelectorAll(".nav-link").forEach((l) => {
                if (!l.closest(".nav-treeview")) {
                  // Don't remove active from submenu items
                  l.classList.remove("active");
                }
              });
            }
          });

          // Toggle current menu
          const isOpen = parentItem.classList.contains("menu-open");
          if (isOpen) {
            parentItem.classList.remove("menu-open");
            subMenu.style.display = "none";
          } else {
            parentItem.classList.add("menu-open");
            subMenu.style.display = "block";
          }
        }
      });
    });
  }

  // Fix image paths for deployment
  fixImagePaths() {
    const cssLink = document.querySelector('link[href*="css/adminlte.css"]');
    if (!cssLink) return;

    const cssHref = cssLink.getAttribute("href");
    const deploymentPath = cssHref.slice(
      0,
      cssHref.indexOf("css/adminlte.css")
    );

    document.querySelectorAll('img[src^="/assets/"]').forEach((img) => {
      const originalSrc = img.getAttribute("src");
      if (originalSrc) {
        const relativeSrc = originalSrc.slice(1);
        img.src = deploymentPath + relativeSrc;
      }
    });
  }

  // Initialize OverlayScrollbars
  initializeScrollbars() {
    const sidebarWrapper = document.querySelector(".sidebar-wrapper");
    if (sidebarWrapper && typeof OverlayScrollbarsGlobal !== "undefined") {
      const Default = {
        scrollbarTheme: "os-theme-light",
        scrollbarAutoHide: "leave",
        scrollbarClickScroll: true,
      };

      OverlayScrollbarsGlobal.OverlayScrollbars(sidebarWrapper, {
        scrollbars: {
          theme: Default.scrollbarTheme,
          autoHide: Default.scrollbarAutoHide,
          clickScroll: Default.scrollbarClickScroll,
        },
      });
    }
  }

  // Set active menu item based on current page
  setActiveMenuItem() {
    const currentPage =
      window.location.pathname.split("/").pop() || "index.html";
    const menuLinks = document.querySelectorAll(".sidebar-menu .nav-link");

    menuLinks.forEach((link) => {
      const href = link.getAttribute("href");
      if (href === currentPage || href === `./${currentPage}`) {
        link.classList.add("active");

        // If it's a submenu item, also open the parent menu
        const parentItem = link.closest(".nav-treeview")?.closest(".nav-item");
        if (parentItem) {
          parentItem.classList.add("menu-open");
          const parentLink = parentItem.querySelector(".nav-link");
          if (parentLink) {
            parentLink.classList.add("active");
          }
        }
      }
    });
  }
}

// Auto-initialize when DOM is loaded
document.addEventListener("DOMContentLoaded", function () {
  // Check if sidebar should be loaded (skip if already exists)
  if (!document.querySelector(".app-sidebar")) {
    const sidebar = new SidebarComponent();
    sidebar.inject();
  }
});

// Export for manual use if needed
window.SidebarComponent = SidebarComponent;