// FULLY FIXED SIDEBAR NAVIGATION FOR PHP DASHBOARD
document.addEventListener("DOMContentLoaded", () => {

  const menuLinks = document.querySelectorAll(".nav-item.has-treeview > .nav-link");

  menuLinks.forEach(link => {
    const navItem = link.parentElement;
    const arrow = link.querySelector(".nav-arrow");
    const submenu = navItem.querySelector(".nav-treeview");

    link.addEventListener("click", (e) => {

      // If it has dropdown / children
      if (arrow) {
        e.preventDefault(); // allow toggle but not page load here

        // Toggle class
        navItem.classList.toggle("menu-open");

        // FIXED → Show WHEN OPEN, hide WHEN CLOSED
        if (submenu) {
          submenu.style.display = navItem.classList.contains("menu-open")
            ? "block"
            : "none";
        }

        // Rotate arrow when open
        arrow.style.transform = navItem.classList.contains("menu-open")
          ? "rotate(90deg)"
          : "rotate(0deg)";

        return;
      }

      // Real .php link → DO NOT block at all
    });
  });

  // KEEP ACTIVE MENU OPEN AFTER PAGE LOAD
  const activeLink = document.querySelector(".nav-link.active");
  if (activeLink) {
    const tree = activeLink.closest(".nav-treeview");
    const parent = activeLink.closest(".nav-item.has-treeview");

    if (tree) tree.style.display = "block";
    if (parent) parent.classList.add("menu-open");

    const arrow = parent?.querySelector(".nav-arrow");
    if (arrow) arrow.style.transform = "rotate(90deg)";
  }

});
