<?php
/**
 * NV oOS public bubble — simple mode.
 *
 * Paste the body (without the opening <?php tag) into a WPCode PHP snippet set
 * to run "everywhere" on the front end. Replace {{GREETING}}.
 *
 * What it does:
 *  1. Guests do not load the slash-command autocomplete bundle, so the
 *     /slash-command/list 401 disappears.
 *  2. The bubble is pinned to light mode (chat.js otherwise follows the OS).
 *  3. A quiet greeting line is added under the panel title.
 *  4. The Jobs / tasks UI is removed as chat.js injects it, and cron-status
 *     monitoring is stopped.
 *  5. The chat-session SSE endpoint is dropped from the bubble config while
 *     the plugin builds it with a literal `session_id` placeholder.
 *
 * Safe to deactivate at any time.
 */

add_action(
	'wp_footer',
	static function () {
		if ( ! is_user_logged_in() ) {
			wp_dequeue_script( 'wp-mcp-ai-slash-commands' );
			wp_dequeue_script( 'wp-mcp-ai-command-autocomplete' );
		}

		$greeting = '{{GREETING}}';

		$js = '(function(){'
			. 'if(!document.querySelector(".wp-mcp-ai-chat-bubble")){return;}'
			. 'try{localStorage.setItem("wp_mcp_ai_dark_mode","false");}catch(e){}'
			. 'function stripConfig(){'
			. 'var inst=window.wpMcpAiChatInstances||{};'
			. 'var ids=Object.keys(inst);'
			. 'for(var i=0;i<ids.length;i++){'
			. 'var el=document.getElementById(ids[i]);'
			. 'if(!el||!el.closest||!el.closest(".wp-mcp-ai-chat-bubble")){continue;}'
			. 'var c=inst[ids[i]];if(!c){continue;}'
			. 'try{delete c.sessionStreamEndpoint;c.chatTasksDrawer=false;}catch(e){}'
			. '}'
			. '}'
			. 'function stopJobs(){'
			. 'if(!window.wpMcpAiCronStatus||!window.wpMcpAiCronStatus.stopMonitoring){return;}'
			. 'var cs=document.querySelectorAll(".wp-mcp-ai-chat-bubble [id^=\'wp-mcp-ai-chat-\']");'
			. 'for(var i=0;i<cs.length;i++){window.wpMcpAiCronStatus.stopMonitoring(cs[i].id);}'
			. '}'
			. 'function stripJobs(){'
			. 'var junk=document.querySelectorAll(".wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__cron-status, .wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-btn, .wp-mcp-ai-chat-bubble .wp-mcp-ai-chat__tasks-drawer");'
			. 'var removed=false;'
			. 'for(var j=0;j<junk.length;j++){if(junk[j].parentNode){junk[j].parentNode.removeChild(junk[j]);removed=true;}}'
			. 'if(removed){stopJobs();}'
			. '}'
			. 'function undark(){'
			. 'var d=document.querySelectorAll(".wp-mcp-ai-chat-bubble .wp-mcp-ai-chat--dark-mode");'
			. 'for(var i=0;i<d.length;i++){d[i].classList.remove("wp-mcp-ai-chat--dark-mode");}'
			. '}'
			. 'var greeting=' . wp_json_encode( $greeting ) . ';'
			. 'function add(){'
			. 'undark();stripJobs();stripConfig();'
			. 'var heads=document.querySelectorAll(".wp-mcp-ai-chat-bubble__panel-header");'
			. 'for(var i=0;i<heads.length;i++){'
			. 'var h=heads[i];'
			. 'if(h.querySelector(".wp-mcp-ai-chat-bubble__panel-subtitle")){continue;}'
			. 'var t=h.querySelector(".wp-mcp-ai-chat-bubble__panel-title");'
			. 'if(!t){continue;}'
			. 'var w=document.createElement("span");'
			. 'w.className="wp-mcp-ai-chat-bubble__panel-titlewrap";'
			. 'h.insertBefore(w,t);'
			. 'w.appendChild(t);'
			. 'var s=document.createElement("span");'
			. 's.className="wp-mcp-ai-chat-bubble__panel-subtitle";'
			. 's.textContent=greeting;'
			. 'w.appendChild(s);'
			. '}'
			. '}'
			. 'stripConfig();'
			. 'if(document.readyState==="loading"){document.addEventListener("DOMContentLoaded",add);}else{add();}'
			. 'if(window.MutationObserver){'
			. 'var mo=new MutationObserver(function(){undark();stripJobs();stripConfig();});'
			. 'var roots=document.querySelectorAll(".wp-mcp-ai-chat-bubble");'
			. 'for(var r=0;r<roots.length;r++){mo.observe(roots[r],{subtree:true,childList:true,attributes:true,attributeFilter:["class"]});}'
			. '}'
			. '})();';

		wp_print_inline_script_tag( $js );
	},
	5
);
