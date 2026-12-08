// Sidebar Navigation Handler for Hotel Classification System
class HotelSidebarNavigation {
  constructor() {
    this.currentRoute = "overview"
    this.init()
  }

  init() {
    this.setupEventListeners()
    this.setupTreeviewToggle()
    this.highlightActiveRoute()
  }

  setupEventListeners() {
    // Handle navigation clicks
    document.querySelectorAll("[data-route]").forEach((link) => {
      link.addEventListener("click", (e) => {
        e.preventDefault()
        const route = e.currentTarget.getAttribute("data-route")
        this.navigateTo(route)
      })
    })

    // Handle logout
    const logoutBtn = document.getElementById("logout-btn")
    if (logoutBtn) {
      logoutBtn.addEventListener("click", (e) => {
        e.preventDefault()
        this.handleLogout()
      })
    }

    // Handle treeview toggles
    document.querySelectorAll(".nav-item > .nav-link").forEach((link) => {
      if (link.querySelector(".nav-arrow")) {
        link.addEventListener("click", (e) => {
          if (!link.hasAttribute("data-route")) {
            e.preventDefault()
            this.toggleTreeview(link.parentElement)
          }
        })
      }
    })
  }

  setupTreeviewToggle() {
    // Initialize treeview functionality
    const treeviewItems = document.querySelectorAll(".nav-item")

    treeviewItems.forEach((item) => {
      const link = item.querySelector(".nav-link")
      const arrow = link?.querySelector(".nav-arrow")

      if (arrow) {
        item.classList.add("has-treeview")
      }
    })
  }

  toggleTreeview(navItem) {
    const isOpen = navItem.classList.contains("menu-open")
    const arrow = navItem.querySelector(".nav-arrow")
    const treeview = navItem.querySelector(".nav-treeview")

    if (isOpen) {
      navItem.classList.remove("menu-open")
      if (treeview) {
        treeview.style.display = "none"
      }
      if (arrow) {
        arrow.style.transform = "rotate(0deg)"
      }
    } else {
      // Close other open treeviews (accordion behavior)
      document.querySelectorAll(".nav-item.menu-open").forEach((openItem) => {
        if (openItem !== navItem) {
          openItem.classList.remove("menu-open")
          const openTreeview = openItem.querySelector(".nav-treeview")
          const openArrow = openItem.querySelector(".nav-arrow")
          if (openTreeview) openTreeview.style.display = "none"
          if (openArrow) openArrow.style.transform = "rotate(0deg)"
        }
      })

      navItem.classList.add("menu-open")
      if (treeview) {
        treeview.style.display = "block"
      }
      if (arrow) {
        arrow.style.transform = "rotate(90deg)"
      }
    }
  }

  navigateTo(route) {
    this.currentRoute = route
    this.highlightActiveRoute()
    this.loadContent(route)

    // Update URL hash
    window.location.hash = route
  }

  highlightActiveRoute() {
    // Remove active class from all links
    document.querySelectorAll(".nav-link").forEach((link) => {
      link.classList.remove("active")
    })

    // Add active class to current route
    const activeLink = document.querySelector(`[data-route="${this.currentRoute}"]`)
    if (activeLink) {
      activeLink.classList.add("active")

      // If it's in a treeview, open the parent
      const parentTreeview = activeLink.closest(".nav-treeview")
      if (parentTreeview) {
        const parentNavItem = parentTreeview.closest(".nav-item")
        if (parentNavItem) {
          parentNavItem.classList.add("menu-open")
          parentTreeview.style.display = "block"
          const arrow = parentNavItem.querySelector(".nav-arrow")
          if (arrow) {
            arrow.style.transform = "rotate(90deg)"
          }
        }
      }
    }
  }

  loadContent(route) {
    // Hide all content sections
    document.querySelectorAll(".content-section").forEach((section) => {
      section.style.display = "none"
    })

    // Show the selected content section
    const contentSection = document.getElementById(`${route}-content`)
    if (contentSection) {
      contentSection.style.display = "block"
    } else {
      // If no specific content section exists, show a placeholder
      this.showPlaceholderContent(route)
    }

    // Update page title and breadcrumb
    this.updatePageTitle(route)
  }

  showPlaceholderContent(route) {
    const container = document.getElementById("content-container")
    const existingPlaceholder = document.getElementById("placeholder-content")

    if (existingPlaceholder) {
      existingPlaceholder.remove()
    }

    const placeholderContent = document.createElement("div")
    placeholderContent.id = "placeholder-content"
    placeholderContent.className = "content-section"
    placeholderContent.innerHTML = `
      <div class="card">
        <div class="card-header">
          <h3 class="card-title">${this.getRouteTitle(route)}</h3>
        </div>
        <div class="card-body">
          <div class="alert alert-info">
            <h5><i class="icon bi bi-info-circle"></i> Coming Soon!</h5>
            This section is under development. Content for "${this.getRouteTitle(route)}" will be available soon.
          </div>
          <p>This page will contain:</p>
          <ul>
            ${this.getRouteFeatures(route)
              .map((feature) => `<li>${feature}</li>`)
              .join("")}
          </ul>
        </div>
      </div>
    `

    container.appendChild(placeholderContent)
  }

  getRouteFeatures(route) {
    const features = {
      hotels: [
        "View all submitted hotels",
        "Filter by state, LGA, or rating",
        "Hotel details and photos",
        "Classification status",
      ],
      "add-sub-admin": [
        "Add new sub-admin form",
        "Assign to specific state",
        "Set permissions and roles",
        "Email invitation system",
      ],
      "view-sub-admins": [
        "List all sub-admins",
        "View assigned states",
        "Performance metrics",
        "Edit/deactivate sub-admins",
      ],
      "view-roles": ["Role management system", "Permission settings", "Role assignments", "Access control"],
      "invite-officer": ["Invite new officers", "Role assignment", "Email templates", "Invitation tracking"],
      "add-agent": [
        "Agent registration form",
        "Assign to sub-admin/state",
        "Contact information",
        "Performance tracking setup",
      ],
      "view-agents": ["List all agents", "Performance metrics", "State/sub-admin assignments", "Agent activity logs"],
      override: ["Review hotel classifications", "Override agent ratings", "Approval workflow", "Rating history"],
      hierarchy: [
        "State → Sub-admin → Agent structure",
        "Interactive hierarchy tree",
        "Coverage mapping",
        "Performance overview",
      ],
      "account-settings": ["Profile management", "Password change", "Notification preferences", "Security settings"],
      "email-templates": ["Template management", "Invitation emails", "Notification templates", "Email customization"],
      "classification-rates": [
        "Rating criteria setup",
        "Star classification rules",
        "Scoring algorithms",
        "Rate adjustments",
      ],
    }

    return features[route] || ["Feature details coming soon..."]
  }

  updatePageTitle(route) {
    const titles = {
      overview: "Overview Dashboard",
      hotels: "Hotels Management",
      "add-sub-admin": "Add Sub-Admin",
      "view-sub-admins": "Sub-Admins List",
      "view-roles": "Roles Management",
      "invite-officer": "Invite Officer",
      "add-agent": "Add Agent",
      "view-agents": "Agents List",
      override: "Override Ratings",
      hierarchy: "View Hierarchy",
      "account-settings": "Account Settings",
      "email-templates": "Email Templates",
      "classification-rates": "Classification Rates",
    }

    const title = titles[route] || "Hotel Admin Dashboard"

    // Update page title
    document.title = `${title} - Amena Hotel Classification`

    // Update breadcrumb and header
    const pageTitle = document.getElementById("page-title")
    const breadcrumbCurrent = document.getElementById("breadcrumb-current")

    if (pageTitle) {
      pageTitle.textContent = title
    }

    if (breadcrumbCurrent) {
      breadcrumbCurrent.textContent = title
    }
  }

  getRouteTitle(route) {
    const titles = {
      overview: "Overview Dashboard",
      hotels: "Hotels Management",
      "add-sub-admin": "Add Sub-Admin",
      "view-sub-admins": "Sub-Admins List",
      "view-roles": "Roles Management",
      "invite-officer": "Invite Officer",
      "add-agent": "Add Agent",
      "view-agents": "Agents List",
      override: "Override Ratings",
      hierarchy: "View Hierarchy",
      "account-settings": "Account Settings",
      "email-templates": "Email Templates",
      "classification-rates": "Classification Rates",
    }

    return titles[route] || "Hotel Admin Dashboard"
  }

  handleLogout() {
    if (confirm("Are you sure you want to logout?")) {
      // Clear session data
      localStorage.clear()
      sessionStorage.clear()

      // Show logout message
      alert("You have been logged out successfully!")

      // In a real application, redirect to login page
      // window.location.href = "/login.html"
      console.log("Redirecting to login page...")
    }
  }

  // Handle browser back/forward buttons
  handleHashChange() {
    const hash = window.location.hash.substring(1)
    if (hash && hash !== this.currentRoute) {
      this.currentRoute = hash
      this.highlightActiveRoute()
      this.loadContent(hash)
    }
  }
}

// Initialize sidebar navigation when DOM is loaded
document.addEventListener("DOMContentLoaded", () => {
  const sidebar = new HotelSidebarNavigation()

  // Handle browser navigation
  window.addEventListener("hashchange", () => {
    sidebar.handleHashChange()
  })

  // Load initial route from hash
  const initialHash = window.location.hash.substring(1)
  if (initialHash) {
    sidebar.navigateTo(initialHash)
  }
})
