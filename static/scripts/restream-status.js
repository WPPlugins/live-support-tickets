/**
 * VideoWhisper Restream Status & Admin Player
 * Handles inline player display for restream administration
 */

(function() {
	'use strict';
	
	var loadTime = Date.now();
	var ageDisplay;
	var refreshBtn;
	
	// Initialize when DOM is ready
	function init() {
		ageDisplay = document.getElementById("restreamsAgeDisplay");
		refreshBtn = document.getElementById("refreshRestreamsBtn");
		
		// Set initial age and update every second
		updateAge();
		setInterval(updateAge, 1000);
		
		// Refresh button click
		if (refreshBtn) {
			refreshBtn.addEventListener("click", function() {
				refreshBtn.classList.add("loading");
				window.location.reload();
			});
		}
	}
	
	// Update age display every second
	function updateAge() {
		if (!ageDisplay) return;
		var elapsed = Math.floor((Date.now() - loadTime) / 1000);
		var text = "";
		if (elapsed < 5) {
			text = "just now";
		} else if (elapsed < 60) {
			text = elapsed + "s ago";
		} else if (elapsed < 3600) {
			var mins = Math.floor(elapsed / 60);
			text = mins + "m ago";
		} else {
			var hours = Math.floor(elapsed / 3600);
			text = hours + "h ago";
		}
		ageDisplay.textContent = text;
	}
	
	// Wait for DOM to be ready
	if (document.readyState === 'loading') {
		document.addEventListener('DOMContentLoaded', init);
	} else {
		init();
	}
	
	// Play button click handlers for inline player
	document.addEventListener("click", function(e) {
		if (e.target.classList && e.target.classList.contains("play-restream-btn")) {
			e.preventDefault();
			var btn = e.target.closest(".play-restream-btn");
			if (!btn) btn = e.target;
			var account = btn.getAttribute("data-account");
			var stream = btn.getAttribute("data-stream");
			var pin = btn.getAttribute("data-pin");
			window.openInlinePlayer(account, stream, pin);
		}
	});
	
	// Expose global functions
	window.openInlinePlayer = function(account, stream, pin) {
		var modal = document.getElementById("inlineRestreamPlayerModal");
		var container = document.getElementById("inlineRestreamPlayerContainer");
		var title = document.getElementById("modalStreamTitle");
		
		if (!modal || !container) {
			console.error("Modal or container not found");
			return;
		}
		
		// Clear previous content
		container.innerHTML = "<div class=\"ui active centered inline loader\"></div>";
		title.textContent = stream + " (Admin Mode)";
		
		// Show modal
		modal.style.display = "block";
		
		// Scroll modal into view
		modal.scrollIntoView({ behavior: "smooth", block: "center" });
		
		// Load player using AJAX
		var params = new URLSearchParams();
		params.append("action", "vws_render_restream_player");
		params.append("account", account);
		params.append("stream", stream);
		params.append("pin", pin);
		params.append("admin", "1");
		
		// Get nonce from localized data
		if (typeof vwsRestreamData !== 'undefined' && vwsRestreamData.nonce) {
			params.append("nonce", vwsRestreamData.nonce);
		}
		
		// Get admin-ajax.php URL from localized data
		var ajaxUrl = (typeof vwsRestreamData !== 'undefined' && vwsRestreamData.ajaxUrl) 
			? vwsRestreamData.ajaxUrl 
			: '/wp-admin/admin-ajax.php';
		
		fetch(ajaxUrl, {
			method: "POST",
			headers: {
				"Content-Type": "application/x-www-form-urlencoded"
			},
			body: params.toString()
		})
		.then(response => response.json())
		.then(json => {
			if (json.success) {
				container.innerHTML = json.data;
			} else {
				var errorMsg = json.data || "Unknown error";
				container.innerHTML = "<div class=\"ui error message\">Failed to load player inline. " + errorMsg + " <a href=\"#\" onclick=\"closeInlinePlayer()\">Close and try Visitor Player instead.</a></div>";
			}
		})
		.catch(error => {
			console.error("Error loading player:", error);
			container.innerHTML = "<div class=\"ui error message\">Failed to load player inline. <a href=\"#\" onclick=\"closeInlinePlayer()\">Close and try Visitor Player instead.</a></div>";
		});
	};
	
	window.closeInlinePlayer = function() {
		var modal = document.getElementById("inlineRestreamPlayerModal");
		if (modal) modal.style.display = "none";
	};
	
})();
