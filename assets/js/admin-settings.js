// SPDX-License-Identifier: GPL-3.0-or-later
/**
 * Save expanded section state to localStorage.
 * Called by the expand/collapse all buttons.
 * Note: Individual section clicks use their own localStorage logic (line 520).
 *
 * @author    NV Digital Solutions
 * @copyright Copyright (c) 2025-2026 NV Digital Solutions
 * @license   GPL-3.0-or-later
 */
window.wpMcpAiSaveExpandedState = function() {
    const sections = document.querySelectorAll('.wp-mcp-ai-section--expanded');
    const expandedIds = Array.from(sections)
        .map(function(section) { return section.getAttribute('id'); })
        .filter(function(id) { return id; });
    
    try {
        localStorage.setItem('wp_mcp_ai_expanded_sections', JSON.stringify(expandedIds));
    } catch (e) {
        // Ignore localStorage errors
    }
};

(function ($) {
    'use strict';
    
    // Debug mode - set to false in production
    const DEBUG = false;
    
    function log(message, data) {
        if (DEBUG && console && console.log) {
            if (data !== undefined) {
                console.log('[NV oOS] ' + message, data);
            } else {
                console.log('[NV oOS] ' + message);
            }
        }
    }
    
    function initColorPickers() {
        log('Initializing color pickers...');
        $('.wp-mcp-ai-color-field').each(function () {
            const $field = $(this);
            const format = ($field.data('format') || 'hex').toString().toLowerCase();

            if ('rgba' === format) {
                return;
            }

            if (typeof $field.wpColorPicker === 'function') {
                $field.wpColorPicker({
                    defaultColor: $field.data('default-color') || false,
                    change: function (event, ui) {
                        $field.val(ui.color.toString());
                    },
                    clear: function () {
                        $field.val('');
                    }
                });
            }
        });
        log('Color pickers initialized');
    }

    function initOllamaHandlers() {
        log('Initializing Ollama handlers...');
        const $button = $('#wp-mcp-ai-test-ollama-connection');
        
        if ($button.length === 0) {
            log('Ollama test button not found on this page');
            return;
        }
        
        // Test Ollama connection
        $button.on('click', function (e) {
            e.preventDefault();
            log('Ollama test button clicked');
            
            const $btn = $(this);
            const $result = $('#wp-mcp-ai-ollama-test-result');
            const endpointUrl = $('input[name="wp_mcp_ai_settings[ollama_endpoint_url]"]').val();

            if (!endpointUrl) {
                $result.html('<span style="color: #d63638;">Please enter an endpoint URL first.</span>');
                return;
            }

            $btn.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting...</span>');
            
            log('Sending AJAX request to test Ollama connection', {
                url: wpMcpAiAdmin.ajaxUrl,
                endpoint: endpointUrl
            });

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_ollama_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    endpoint_url: endpointUrl
                }
            }, {
                success: function (response) {
                    log('Ollama test response:', response);
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error, jqXHR) {
                    log('Ollama test error:', { error: error, status: jqXHR.status });
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    log('Ollama test complete');
                    $btn.prop('disabled', false).text('Test Connection');
                }
            });
        });
        log('Ollama handlers initialized');

        // Fetch Ollama models
        $('#wp-mcp-ai-fetch-ollama-models').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $modelsList = $('#wp-mcp-ai-ollama-models-list');
            const endpointUrl = $('input[name="wp_mcp_ai_settings[ollama_endpoint_url]"]').val();

            if (!endpointUrl) {
                $modelsList.html('<p style="color: #d63638;">Please enter an endpoint URL first.</p>');
                return;
            }

            $button.prop('disabled', true).text('Fetching...');
            $modelsList.html('<p>Loading models...</p>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_fetch_ollama_models',
                    nonce: wpMcpAiAdmin.nonce,
                    endpoint_url: endpointUrl
                }
            }, {
                success: function (response) {
                    if (response.success && response.data.models.length > 0) {
                        let html = '<p><strong>Available models:</strong></p><ul style="list-style: disc; margin-left: 20px;">';
                        response.data.models.forEach(function (model) {
                            const sizeInfo = model.size ? ' (' + formatBytes(model.size) + ')' : '';
                            const cloudBadge = model.is_cloud
                                ? ' <span class="wp-mcp-ai-model-cloud-badge" title="Cloud-hosted model">&#x2601;</span>'
                                : '';
                            html += '<li style="margin-bottom: 5px;">';
                            html += '<a href="#" class="wp-mcp-ai-select-ollama-model" data-model="' + model.name + '">';
                            html += model.name + sizeInfo;
                            html += '</a>';
                            html += cloudBadge;
                            if (model.family) {
                                html += ' - ' + model.family;
                            }
                            html += '</li>';
                        });
                        html += '</ul>';
                        $modelsList.html(html);
                    } else if (response.success && response.data.models.length === 0) {
                        $modelsList.html('<p style="color: #d63638;">No models found. Make sure Ollama is running and has models installed.</p>');
                    } else {
                        $modelsList.html('<p style="color: #d63638;">Error: ' + response.data.message + '</p>');
                    }
                },
                error: function (error) {
                    $modelsList.html('<p style="color: #d63638;">' + (error.userMessage || 'Failed to fetch models') + '</p>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Fetch Models');
                }
            });
        });

        // Handle Ollama model selection
        $(document).on('click', '.wp-mcp-ai-select-ollama-model', function (e) {
            e.preventDefault();
            const modelName = $(this).data('model');
            $('input[name="wp_mcp_ai_settings[ollama_model]"]').val(modelName);
            $('#wp-mcp-ai-ollama-models-list').prepend('<p style="color: #00a32a; font-weight: bold;">Selected: ' + modelName + '</p>');
        });
    }

    function initLMStudioHandlers() {
        // Test LM Studio connection
        $('#wp-mcp-ai-test-lm-studio-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-lm-studio-test-result');
            const endpointUrl = $('input[name="wp_mcp_ai_settings[lm_studio_endpoint_url]"]').val();

            if (!endpointUrl) {
                $result.html('<span style="color: #d63638;">Please enter an endpoint URL first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_lm_studio_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    endpoint_url: endpointUrl
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });

        // Fetch LM Studio models
        $('#wp-mcp-ai-fetch-lm-studio-models').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $modelsList = $('#wp-mcp-ai-lm-studio-models-list');
            const endpointUrl = $('input[name="wp_mcp_ai_settings[lm_studio_endpoint_url]"]').val();

            if (!endpointUrl) {
                $modelsList.html('<p style="color: #d63638;">Please enter an endpoint URL first.</p>');
                return;
            }

            $button.prop('disabled', true).text('Fetching...');
            $modelsList.html('<p>Loading models...</p>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_fetch_lm_studio_models',
                    nonce: wpMcpAiAdmin.nonce,
                    endpoint_url: endpointUrl
                }
            }, {
                success: function (response) {
                    if (response.success && response.data.models.length > 0) {
                        let html = '<p><strong>Available models:</strong></p><ul style="list-style: disc; margin-left: 20px;">';
                        response.data.models.forEach(function (model) {
                            html += '<li style="margin-bottom: 5px;">';
                            html += '<a href="#" class="wp-mcp-ai-select-lm-studio-model" data-model="' + model.id + '">';
                            html += model.id;
                            html += '</a>';
                            html += '</li>';
                        });
                        html += '</ul>';
                        $modelsList.html(html);
                    } else if (response.success && response.data.models.length === 0) {
                        $modelsList.html('<p style="color: #d63638;">No models found. Make sure LM Studio server is running and has models loaded.</p>');
                    } else {
                        $modelsList.html('<p style="color: #d63638;">Error: ' + response.data.message + '</p>');
                    }
                },
                error: function (error) {
                    $modelsList.html('<p style="color: #d63638;">' + (error.userMessage || 'Failed to fetch models') + '</p>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Fetch Models');
                }
            });
        });

        // Handle LM Studio model selection
        $(document).on('click', '.wp-mcp-ai-select-lm-studio-model', function (e) {
            e.preventDefault();
            const modelName = $(this).data('model');
            $('input[name="wp_mcp_ai_settings[lm_studio_model]"]').val(modelName);
            $('#wp-mcp-ai-lm-studio-models-list').prepend('<p style="color: #00a32a; font-weight: bold;">Selected: ' + modelName + '</p>');
        });
    	}

    function initUnslothHandlers() {
        const MASKED_SECRET = '**************';

        function collectUnslothRequestData(action) {
            const data = {
                action: action,
                nonce: wpMcpAiAdmin.nonce,
                endpoint_url: $('input[name="wp_mcp_ai_settings[unsloth_endpoint_url]"]').val() || ''
            };
            const apiKey = $('input[name="wp_mcp_ai_settings[unsloth_api_key]"]').val() || '';
            if (apiKey && apiKey !== MASKED_SECRET) {
                data.api_key = apiKey;
            }
            const model = $('input[name="wp_mcp_ai_settings[unsloth_model]"]').val() || '';
            if (model) {
                data.model = model;
            }
            return data;
        }

        function setUnslothResult($result, message, isError) {
            $result.empty();
            const span = document.createElement('span');
            span.style.color = isError ? '#d63638' : '#00a32a';
            span.textContent = message;
            $result.append(span);
        }

        // Test Unsloth connection.
        $('#wp-mcp-ai-test-unsloth-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-unsloth-test-result');
            const data = collectUnslothRequestData('wp_mcp_ai_test_unsloth_connection');

            if (!data.endpoint_url) {
                setUnslothResult($result, 'Please enter an endpoint URL first.', true);
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            setUnslothResult($result, 'Connecting...', false);

            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: data
            }, {
                success: function (response) {
                    if (response.success) {
                        let message = (response.data && response.data.message) ? response.data.message : 'Connected';
                        if (response.data && typeof response.data.model_count === 'number') {
                            message += ' (' + response.data.model_count + ' model' + (1 === response.data.model_count ? '' : 's') + ' available)';
                        }
                        setUnslothResult($result, '\u2713 ' + message, false);
                    } else {
                        const message = (response.data && response.data.message) ? response.data.message : 'Connection failed';
                        setUnslothResult($result, '\u2717 ' + message, true);
                    }
                },
                error: function (error) {
                    setUnslothResult($result, '\u2717 ' + ((error && error.userMessage) ? error.userMessage : 'Connection failed'), true);
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });

        // Fetch Unsloth models.
        $('#wp-mcp-ai-fetch-unsloth-models').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $modelsList = $('#wp-mcp-ai-unsloth-models-list');
            const data = collectUnslothRequestData('wp_mcp_ai_fetch_unsloth_models');

            if (!data.endpoint_url) {
                $modelsList.empty().text('Please enter an endpoint URL first.');
                return;
            }

            $button.prop('disabled', true).text('Fetching...');
            $modelsList.text('Loading models...');

            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: data
            }, {
                success: function (response) {
                    if (response.success && response.data && Array.isArray(response.data.models) && response.data.models.length > 0) {
                        $modelsList.empty();

                        const heading = document.createElement('p');
                        const strong = document.createElement('strong');
                        strong.textContent = 'Available models:';
                        heading.appendChild(strong);
                        $modelsList.append(heading);

                        const list = document.createElement('ul');
                        list.setAttribute('style', 'list-style: disc; margin-left: 20px;');
                        response.data.models.forEach(function (entry) {
                            const modelId = (typeof entry === 'string') ? entry : (entry && entry.id ? entry.id : '');
                            if (!modelId) {
                                return;
                            }
                            const item = document.createElement('li');
                            item.setAttribute('style', 'margin-bottom: 5px;');

                            const link = document.createElement('a');
                            link.href = '#';
                            link.className = 'wp-mcp-ai-select-unsloth-model';
                            link.setAttribute('data-model', modelId);
                            link.textContent = modelId;
                            item.appendChild(link);
                            item.appendChild(document.createTextNode(' '));

                            const useButton = document.createElement('button');
                            useButton.type = 'button';
                            useButton.className = 'button button-small wp-mcp-ai-use-unsloth-model';
                            useButton.setAttribute('data-model', modelId);
                            useButton.textContent = 'Use model';
                            item.appendChild(useButton);

                            list.appendChild(item);
                        });
                        $modelsList.append(list);
                    } else if (response.success) {
                        $modelsList.empty().text('No models found. Make sure Unsloth is running and a model is loaded.');
                    } else {
                        const message = (response.data && response.data.message) ? response.data.message : 'Failed to fetch models';
                        $modelsList.empty().text(message);
                    }
                },
                error: function (error) {
                    $modelsList.empty().text((error && error.userMessage) ? error.userMessage : 'Failed to fetch models');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Fetch Models');
                }
            });
        });

        // Select an Unsloth model from the fetched list.
        $(document).on('click', '.wp-mcp-ai-select-unsloth-model, .wp-mcp-ai-use-unsloth-model', function (e) {
            e.preventDefault();
            const modelId = $(this).attr('data-model') || $(this).data('model');
            if (!modelId) {
                return;
            }
            $('input[name="wp_mcp_ai_settings[unsloth_model]"]').val(modelId);
            const notice = document.createElement('p');
            notice.setAttribute('style', 'color: #00a32a; font-weight: bold;');
            notice.textContent = 'Selected: ' + modelId;
            $('#wp-mcp-ai-unsloth-models-list').prepend(notice);
        });
    }

	function initUnlimitedOcrHandlers() {
		// Test Unlimited-OCR connection.
		$('#wp-mcp-ai-test-unlimited-ocr-connection').on('click', function (e) {
			e.preventDefault();
			const $button = $(this);
			const $result = $('#wp-mcp-ai-unlimited-ocr-test-result');
			const endpointUrl = $('input[name="wp_mcp_ai_settings[unlimited_ocr_endpoint_url]"]').val();

			if (!endpointUrl) {
				$result.html('<span style="color: #d63638;">Please enter an endpoint URL first.</span>');
				return;
			}

			$button.prop('disabled', true).text('Testing...');
			$result.html('<span style="color: #3c434a;">Connecting...</span>');

			$.wpMcpAiAjax({
				url: wpMcpAiAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wp_mcp_ai_test_unlimited_ocr_connection',
					nonce: wpMcpAiAdmin.nonce,
					endpoint_url: endpointUrl
				}
			}, {
				success: function (response) {
					if (response.success) {
						let msg = response.data.message;
						if (response.data.models && response.data.models.length > 0) {
							msg += ' Models: ' + response.data.models.join(', ');
						}
						$result.html('<span style="color: #00a32a;">&#10003; ' + msg + '</span>');
					} else {
						$result.html('<span style="color: #d63638;">&#10007; ' + response.data.message + '</span>');
					}
				},
				error: function (error) {
					$result.html('<span style="color: #d63638;">&#10007; ' + (error.userMessage || 'Connection failed') + '</span>');
				},
				complete: function () {
					$button.prop('disabled', false).text('Test Connection');
				}
			});
		});
	}

	function initDeepseekOcrHandlers() {
		// Test DeepSeek-OCR connection.
		$('#wp-mcp-ai-test-deepseek-ocr-connection').on('click', function (e) {
			e.preventDefault();
			const $button = $(this);
			const $result = $('#wp-mcp-ai-deepseek-ocr-test-result');
			const endpointUrl = $('input[name="wp_mcp_ai_settings[deepseek_ocr_endpoint_url]"]').val();

			if (!endpointUrl) {
				$result.html('<span style="color: #d63638;">Please enter an endpoint URL first.</span>');
				return;
			}

			$button.prop('disabled', true).text('Testing...');
			$result.html('<span style="color: #3c434a;">Connecting...</span>');

			$.wpMcpAiAjax({
				url: wpMcpAiAdmin.ajaxUrl,
				type: 'POST',
				data: {
					action: 'wp_mcp_ai_test_deepseek_ocr_connection',
					nonce: wpMcpAiAdmin.nonce,
					endpoint_url: endpointUrl
				}
			}, {
				success: function (response) {
					if (response.success) {
						let msg = response.data.message;
						if (response.data.models && response.data.models.length > 0) {
							msg += ' Models: ' + response.data.models.join(', ');
						}
						$result.html('<span style="color: #00a32a;">&#10003; ' + msg + '</span>');
					} else {
						$result.html('<span style="color: #d63638;">&#10007; ' + response.data.message + '</span>');
					}
				},
				error: function (error) {
					$result.html('<span style="color: #d63638;">&#10007; ' + (error.userMessage || 'Connection failed') + '</span>');
				},
				complete: function () {
					$button.prop('disabled', false).text('Test Connection');
				}
			});
		});
	}

    	function formatBytes(bytes, decimals) {
        if (bytes === 0) return '0 Bytes';
        const k = 1024;
        const dm = decimals < 0 ? 0 : decimals;
        const sizes = ['Bytes', 'KB', 'MB', 'GB', 'TB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        return parseFloat((bytes / Math.pow(k, i)).toFixed(dm)) + ' ' + sizes[i];
    }

    function initCloudwaysHandlers() {
        // Fetch Cloudways data
        $('#wp-mcp-ai-fetch-cloudways-data').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-cloudways-fetch-result');
            const $serversList = $('#wp-mcp-ai-cloudways-servers-list');
            const $appsList = $('#wp-mcp-ai-cloudways-apps-list');
            const email = $('input[name="wp_mcp_ai_settings[cloudways_email]"]').val();
            const apiKey = $('input[name="wp_mcp_ai_settings[cloudways_api_key]"]').val();

            if (!email || !apiKey) {
                $result.html('<span style="color: #d63638;">Please enter both email and API key first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Fetching...');
            $result.html('<span style="color: #3c434a;">Connecting to Cloudways...</span>');
            $serversList.html('');
            $appsList.html('');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_fetch_cloudways_data',
                    nonce: wpMcpAiAdmin.nonce,
                    email: email,
                    api_key: apiKey
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ Successfully fetched Cloudways data</span>');

                        // Display servers
                        if (response.data.servers && response.data.servers.length > 0) {
                            const $serversList = $('#wp-mcp-ai-cloudways-servers-list');
                            $serversList.empty();
                            
                            const $serversTitle = $('<p><strong>Select a server:</strong></p>');
                            const $serversUl = $('<ul style="list-style: disc; margin-left: 20px;"></ul>');
                            
                            response.data.servers.forEach(function (server) {
                                const $li = $('<li style="margin-bottom: 5px;"></li>');
                                const $link = $('<a href="#" class="wp-mcp-ai-select-cloudways-server"></a>');
                                $link.attr('data-server-id', server.id);
                                $link.text(server.label + ' (ID: ' + server.id + ', Status: ' + server.status + ')');
                                $li.append($link);
                                $serversUl.append($li);
                            });
                            
                            $serversList.append($serversTitle).append($serversUl);
                        }

                        // Display apps
                        if (response.data.apps && response.data.apps.length > 0) {
                            const $appsList = $('#wp-mcp-ai-cloudways-apps-list');
                            $appsList.empty();
                            
                            const $appsTitle = $('<p><strong>Select an application:</strong></p>');
                            const $appsUl = $('<ul style="list-style: disc; margin-left: 20px;"></ul>');
                            
                            response.data.apps.forEach(function (app) {
                                const $li = $('<li style="margin-bottom: 5px;"></li>');
                                const $link = $('<a href="#" class="wp-mcp-ai-select-cloudways-app"></a>');
                                $link.attr('data-app-id', app.id);
                                $link.attr('data-server-id', app.server_id);
                                $link.text(app.label + ' (ID: ' + app.id + ')');
                                $li.append($link);
                                $appsUl.append($li);
                            });
                            
                            $appsList.append($appsTitle).append($appsUl);
                        }
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Failed to connect to Cloudways') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Fetch Cloudways Data');
                }
            });
        });

        // Handle server selection
        $(document).on('click', '.wp-mcp-ai-select-cloudways-server', function (e) {
            e.preventDefault();
            const serverId = $(this).data('server-id');
            $('input[name="wp_mcp_ai_settings[cloudways_server_id]"]').val(serverId);
            
            const $message = $('<p style="color: #00a32a; font-weight: bold;"></p>');
            $message.text('Selected Server ID: ' + serverId);
            $('#wp-mcp-ai-cloudways-servers-list').prepend($message);
        });

        // Handle app selection
        $(document).on('click', '.wp-mcp-ai-select-cloudways-app', function (e) {
            e.preventDefault();
            const appId = $(this).data('app-id');
            const serverId = $(this).data('server-id');
            $('input[name="wp_mcp_ai_settings[cloudways_app_id]"]').val(appId);
            $('input[name="wp_mcp_ai_settings[cloudways_server_id]"]').val(serverId);
            
            const $message = $('<p style="color: #00a32a; font-weight: bold;"></p>');
            $message.text('Selected App ID: ' + appId + ' (Server ID: ' + serverId + ')');
            $('#wp-mcp-ai-cloudways-apps-list').prepend($message);
        });
    }

    function initCloudflareHandlers() {
        // Test Cloudflare connection
        $('#wp-mcp-ai-test-cloudflare-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-cloudflare-test-result');
            const $zoneInfo = $('#wp-mcp-ai-cloudflare-zone-info');
            const zoneId = $('input[name="wp_mcp_ai_settings[cloudflare_zone_id]"]').val();
            const apiToken = $('input[name="wp_mcp_ai_settings[cloudflare_api_token]"]').val();

            if (!zoneId || !apiToken) {
                $result.html('<span style="color: #d63638;">Please enter both Zone ID and API Token first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to Cloudflare...</span>');
            $zoneInfo.html('');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_cloudflare_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    zone_id: zoneId,
                    api_token: apiToken
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                        
                        // Display zone information if available
                        if (response.data.zone_info) {
                            const info = response.data.zone_info;
                            let html = '<div style="background: #f0f0f1; padding: 10px; border-radius: 4px; margin-top: 10px;">';
                            html += '<p style="margin: 0 0 5px 0;"><strong>Zone Information:</strong></p>';
                            html += '<ul style="margin: 0; padding-left: 20px;">';
                            if (info.name) {
                                html += '<li><strong>Domain:</strong> ' + info.name + '</li>';
                            }
                            if (info.status) {
                                html += '<li><strong>Status:</strong> ' + info.status + '</li>';
                            }
                            if (info.plan) {
                                html += '<li><strong>Plan:</strong> ' + info.plan + '</li>';
                            }
                            html += '</ul></div>';
                            $zoneInfo.html(html);
                        }
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                        $zoneInfo.html('');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                    $zoneInfo.html('');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    function initBraveSearchHandlers() {
        // Test Brave Search connection
        $('#wp-mcp-ai-test-brave-search-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-brave-search-test-result');
            const apiKey = $('input[name="wp_mcp_ai_settings[brave_search_api_key]"]').val();

            if (!apiKey) {
                $result.html('<span style="color: #d63638;">Please enter an API key first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to Brave Search...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_brave_search_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    api_key: apiKey
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize Tavily connection test handler
     */
    function initTavilyHandlers() {
        // Test Tavily connection
        $('#wp-mcp-ai-test-tavily-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-tavily-test-result');
            const apiKey = $('input[name="wp_mcp_ai_settings[tavily_api_key]"]').val();

            if (!apiKey) {
                $result.html('<span style="color: #d63638;">Please enter an API key first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to Tavily...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_tavily_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    api_key: apiKey
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize Mubert connection test handler
     */
    function initMubertHandlers() {
        // Test Mubert connection
        $('#wp-mcp-ai-test-mubert-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-mubert-test-result');
            const apiKey = $('input[name="wp_mcp_ai_settings[mubert_api_key]"]').val();

            if (!apiKey) {
                $result.html('<span style="color: #d63638;">Please enter an API key first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to Mubert...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_mubert_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    api_key: apiKey
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize Yahoo Sports connection test handler
     */
    function initYahooHandlers() {
        // Test Yahoo connection
        $('#wp-mcp-ai-test-yahoo-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-yahoo-test-result');
            const clientId = $('input[name="wp_mcp_ai_settings[yahoo_client_id]"]').val();
            const clientSecret = $('input[name="wp_mcp_ai_settings[yahoo_client_secret]"]').val();

            if (!clientId || !clientSecret) {
                $result.html('<span style="color: #d63638;">Please enter both Client ID and Client Secret first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Validating Yahoo credentials...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_yahoo_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    client_id: clientId,
                    client_secret: clientSecret
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        let message = '✓ ' + response.data.message;
                        if (response.data.note) {
                            message += '<br><small>' + response.data.note + '</small>';
                        }
                        $result.html('<span style="color: #00a32a;">' + message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection test failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize remove.bg connection test handler
     */
    function initRemovebgHandlers() {
        // Test remove.bg connection
        $('#wp-mcp-ai-test-removebg-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-removebg-test-result');
            const apiKey = $('input[name="wp_mcp_ai_settings[removebg_api_key]"]').val();

            if (!apiKey) {
                $result.html('<span style="color: #d63638;">Please enter an API key first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to remove.bg...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_removebg_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    api_key: apiKey
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize Flowhub connection test handler
     */
    function initFlowhubHandlers() {
        // Test Flowhub connection
        $('#wp-mcp-ai-test-flowhub-connection').on('click', function (e) {
            e.preventDefault();
            const $button = $(this);
            const $result = $('#wp-mcp-ai-flowhub-test-result');
            const apiKey = $('input[name="wp_mcp_ai_settings[flowhub_api_key]"]').val();
            const clientId = $('input[name="wp_mcp_ai_settings[flowhub_client_id]"]').val();
            const clientSecret = $('input[name="wp_mcp_ai_settings[flowhub_client_secret]"]').val();
            const locationId = $('input[name="wp_mcp_ai_settings[flowhub_location_id]"]').val();

            if (!apiKey || !clientId || !clientSecret || !locationId) {
                $result.html('<span style="color: #d63638;">Please enter all Flowhub credentials first.</span>');
                return;
            }

            $button.prop('disabled', true).text('Testing...');
            $result.html('<span style="color: #3c434a;">Connecting to Flowhub...</span>');

            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_test_flowhub_connection',
                    nonce: wpMcpAiAdmin.nonce,
                    api_key: apiKey,
                    client_id: clientId,
                    client_secret: clientSecret,
                    location_id: locationId
                }
            }, {
                success: function (response) {
                    if (response.success) {
                        $result.html('<span style="color: #00a32a;">✓ ' + response.data.message + '</span>');
                    } else {
                        $result.html('<span style="color: #d63638;">✗ ' + response.data.message + '</span>');
                    }
                },
                error: function (error) {
                    $result.html('<span style="color: #d63638;">✗ ' + (error.userMessage || 'Connection failed') + '</span>');
                },
                complete: function () {
                    $button.prop('disabled', false).text('Test Connection');
                }
            });
        });
    }

    /**
     * Initialize collapsible accordion sections
     */
    function initAccordion() {
        log('Initializing accordion sections...');
        
        // Handle section header clicks
        $(document).on('click', '.wp-mcp-ai-section__header', function(e) {
            e.preventDefault();
            const $header = $(this);
            const $section = $header.closest('.wp-mcp-ai-section');
            const isExpanded = $section.hasClass('wp-mcp-ai-section--expanded');
            
            if (isExpanded) {
                $section.removeClass('wp-mcp-ai-section--expanded');
                $header.attr('aria-expanded', 'false');
            } else {
                $section.addClass('wp-mcp-ai-section--expanded');
                $header.attr('aria-expanded', 'true');
            }
            
            log('Section toggled:', $section.find('.wp-mcp-ai-section__title').text());
        });
        
        // Expand all button
        $(document).on('click', '.wp-mcp-ai-expand-all', function(e) {
            e.preventDefault();
            $('.wp-mcp-ai-section').addClass('wp-mcp-ai-section--expanded');
            $('.wp-mcp-ai-section__header').attr('aria-expanded', 'true');
            log('All sections expanded');
            if (typeof window.wpMcpAiSaveExpandedState === 'function') {
                window.wpMcpAiSaveExpandedState();
            }
        });
        
        // Collapse all button
        $(document).on('click', '.wp-mcp-ai-collapse-all', function(e) {
            e.preventDefault();
            $('.wp-mcp-ai-section').removeClass('wp-mcp-ai-section--expanded');
            $('.wp-mcp-ai-section__header').attr('aria-expanded', 'false');
            log('All sections collapsed');
            if (typeof window.wpMcpAiSaveExpandedState === 'function') {
                window.wpMcpAiSaveExpandedState();
            }
        });
        
        // Keyboard accessibility
        $(document).on('keydown', '.wp-mcp-ai-section__header', function(e) {
            if (e.key === 'Enter' || e.key === ' ') {
                e.preventDefault();
                $(this).click();
            }
        });
        
        // Restore expanded state from localStorage
        const expandedSections = localStorage.getItem('wp_mcp_ai_expanded_sections');
        if (expandedSections) {
            try {
                const sections = JSON.parse(expandedSections);
                // Cache jQuery selectors for better performance
                const $allSections = $('.wp-mcp-ai-section');
                const $allHeaders = $('.wp-mcp-ai-section__header');
                // First, collapse all sections
                $allSections.removeClass('wp-mcp-ai-section--expanded');
                $allHeaders.attr('aria-expanded', 'false');
                // Then expand only the saved sections
                sections.forEach(function(id) {
                    const $section = $('#' + id);
                    $section.addClass('wp-mcp-ai-section--expanded');
                    $section.find('.wp-mcp-ai-section__header').attr('aria-expanded', 'true');
                });
                log('Restored expanded sections from localStorage:', sections);
            } catch (e) {
                log('Error parsing expanded sections:', e);
            }
        }
        // If no localStorage, all sections remain expanded (default from PHP)
        
        // Save expanded state to localStorage (after toggle completes)
        $(document).on('click', '.wp-mcp-ai-section__header', function() {
            // Use requestAnimationFrame to ensure this runs after the DOM has updated
            if (window.requestAnimationFrame) {
                window.requestAnimationFrame(function() {
                    const expandedIds = [];
                    $('.wp-mcp-ai-section--expanded').each(function() {
                        const id = $(this).attr('id');
                        if (id) {
                            expandedIds.push(id);
                        }
                    });
                    localStorage.setItem('wp_mcp_ai_expanded_sections', JSON.stringify(expandedIds));
                    log('Saved expanded sections to localStorage:', expandedIds);
                });
            } else {
                // Fallback for older browsers
                setTimeout(function() {
                    const expandedIds = [];
                    $('.wp-mcp-ai-section--expanded').each(function() {
                        const id = $(this).attr('id');
                        if (id) {
                            expandedIds.push(id);
                        }
                    });
                    localStorage.setItem('wp_mcp_ai_expanded_sections', JSON.stringify(expandedIds));
                    log('Saved expanded sections to localStorage:', expandedIds);
                }, 50);
            }
        });
        
        log('Accordion initialized');
    }

    $(function () {
        log('DOM ready, initializing NV oOS admin handlers...');
        
        // Initialize accordion first - it doesn't require wpMcpAiAdmin
        initAccordion();
        
        // Check if wpMcpAiAdmin is defined for AJAX features
        if (typeof wpMcpAiAdmin === 'undefined') {
            console.warn('[NV oOS] WARNING: wpMcpAiAdmin is not defined! AJAX features will not be available, but accordion should work.');
            log('All admin handlers initialized (accordion only - no AJAX)');
            return;
        }
        log('wpMcpAiAdmin loaded:', wpMcpAiAdmin);
        
        	initColorPickers();
        	initOllamaHandlers();
        	initLMStudioHandlers();
        	initUnslothHandlers();
        	initUnlimitedOcrHandlers();
        	initDeepseekOcrHandlers();
        	initCloudwaysHandlers();
        initCloudflareHandlers();
        initBraveSearchHandlers();
        initTavilyHandlers();
        initMubertHandlers();
        initYahooHandlers();
        initRemovebgHandlers();
        initFlowhubHandlers();
        initTokenUsageHandlers();
        initProviderPriorityList();
        initEmbeddedModelManagement();
        initLlamaBinaryDownload();
        initLlamaReinstallButton();
        
        log('All admin handlers initialized successfully');
    });
    
    /**
     * Initialize token usage management handlers.
     */
    function initTokenUsageHandlers() {
        log('Initializing token usage handlers...');
        
        // Reset user token usage
        $('#wp-mcp-ai-reset-user-usage').on('click', function(e) {
            e.preventDefault();
            log('Reset user usage button clicked');
            
            const $btn = $(this);
            const originalText = $btn.text();
            const confirmMessage = $btn.data('confirm');
            
            if (!confirm(confirmMessage)) {
                log('User cancelled reset operation');
                return;
            }
            
            $btn.prop('disabled', true).text('Resetting...');
            
            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_reset_user_token_usage',
                    nonce: wpMcpAiAdmin.nonce
                }
            }, {
                success: function(response) {
                    log('Reset user usage response:', response);
                    if (response.success) {
                        alert(response.data.message);
                        location.reload();
                    } else {
                        alert(response.data.message || 'Failed to reset token usage.');
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function(error) {
                    log('Reset user usage error:', error);
                    alert(error.userMessage || 'Error resetting token usage');
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });
        
        // Reset all token usage
        $('#wp-mcp-ai-reset-all-usage').on('click', function(e) {
            e.preventDefault();
            log('Reset all usage button clicked');
            
            const $btn = $(this);
            const originalText = $btn.text();
            const confirmMessage = $btn.data('confirm');
            
            if (!confirm(confirmMessage)) {
                log('User cancelled reset operation');
                return;
            }
            
            $btn.prop('disabled', true).text('Resetting...');
            
            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_reset_all_token_usage',
                    nonce: wpMcpAiAdmin.nonce
                }
            }, {
                success: function(response) {
                    log('Reset all usage response:', response);
                    if (response.success) {
                        alert(response.data.message);
                        location.reload();
                    } else {
                        alert(response.data.message || 'Failed to reset token usage.');
                        $btn.prop('disabled', false).text(originalText);
                    }
                },
                error: function(error) {
                    log('Reset all usage error:', error);
                    alert(error.userMessage || 'Error resetting token usage');
                    $btn.prop('disabled', false).text(originalText);
                }
            });
        });
        
        log('Token usage handlers initialized');
    }

    /**
     * Initialize provider priority list sortable.
     */
    function initProviderPriorityList() {
        log('Initializing provider priority list sortable...');
        
        const $sortable = $('#wp-mcp-ai-provider-sortable');
        
        if ($sortable.length && typeof $sortable.sortable === 'function') {
            $sortable.sortable({
                axis: 'y',
                handle: '.dashicons-menu',
                cursor: 'move',
                placeholder: 'wp-mcp-ai-provider-item ui-sortable-placeholder',
                opacity: 0.8,
                tolerance: 'pointer',
                update: function(_event, _ui) {
                    log('Provider list reordered');
                    // Update hidden input values to maintain order
                    $sortable.find('li').each(function(_index) {
                        const $item = $(this);
                        const provider = $item.data('provider');
                        $item.find('input[type="hidden"]').val(provider);
                    });
                }
            });
            log('Provider priority list sortable initialized');
        }
    }

    /**
     * Initialize embedded model management handlers.
     */
    function initEmbeddedModelManagement() {
        log('Initializing embedded model management...');
        
        const $container = $('.wp-mcp-ai-embedded-model-management');
        
        if ($container.length === 0) {
            log('Embedded model management container not found on this page');
            return;
        }
        
        const nonce = $container.data('nonce');
        
        // Handle download button clicks
        $container.on('click', '.wp-mcp-ai-download-model', function(e) {
            e.preventDefault();
            
            const $btn = $(this);
            const $row = $btn.closest('.wp-mcp-ai-model-row');
            const modelSlug = $btn.data('model-slug');
            
            log('Download button clicked', { model: modelSlug });
            
            if (!modelSlug) {
                alert('Invalid model specified.');
                return;
            }
            
            if (!confirm('This will download the model to your server. Depending on the model size and your connection speed, this may take several minutes. Continue?')) {
                return;
            }
            
            // Disable button and show progress
            $btn.prop('disabled', true).text('Downloading...');
            $row.find('.wp-mcp-ai-model-status').html('<span class="dashicons dashicons-update dashicons-spin"></span> Downloading...');
            
            log('Sending download request', {
                url: wpMcpAiAdmin.ajaxUrl,
                model: modelSlug
            });
            
            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                timeout: 600000, // 10 minutes timeout for large downloads
                data: {
                    action: 'wp_mcp_ai_download_embedded_model',
                    nonce: nonce,
                    model: modelSlug
                }
            }, {
                success: function(response) {
                    log('Download successful', response);

                    if (response.success) {
                        const modelName = $row.data('model-name') || modelSlug;

                        // Show success message with model identifier
                        alert('Model downloaded successfully!\n\n' +
                              'Model: ' + modelName + '\n' +
                              'Model Identifier: ' + modelSlug + '\n\n' +
                              'Use this identifier when configuring assistants with the Embedded provider.');

                        // Reload the page to show the updated table with usage instructions
                        window.location.reload();
                    } else {
                        $btn.prop('disabled', false).text('Download');
                        $row.find('.wp-mcp-ai-model-status')
                            .html('<span class="dashicons dashicons-download"></span> Not Downloaded');
                        alert('Download failed: ' + (response.data || 'Unknown error'));
                    }
                },
                error: function() {
                    log('Download failed');
                    $btn.prop('disabled', false).text('Download');
                    $row.find('.wp-mcp-ai-model-status')
                        .html('<span class="dashicons dashicons-download"></span> Not Downloaded');
                    alert('Download failed. Please check your connection and try again.');
                }
            });
        });
        
        // Handle delete button clicks
        $container.on('click', '.wp-mcp-ai-delete-model', function(e) {
            e.preventDefault();
            
            const $btn = $(this);
            const _$row = $btn.closest('.wp-mcp-ai-model-row');
            const modelSlug = $btn.data('model-slug');
            
            log('Delete button clicked', { model: modelSlug });
            
            if (!modelSlug) {
                alert('Invalid model specified.');
                return;
            }
            
            if (!confirm('Are you sure you want to delete this model? This action cannot be undone.')) {
                return;
            }
            
            // Disable button and show progress
            $btn.prop('disabled', true).text('Deleting...');
            
            log('Sending delete request', {
                url: wpMcpAiAdmin.ajaxUrl,
                model: modelSlug
            });
            
            // Use the error service for consistent error handling
            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'wp_mcp_ai_delete_embedded_model',
                    nonce: nonce,
                    model: modelSlug
                }
            }, {
                success: function(response) {
                    log('Delete successful', response);

                    if (response.success) {
                        alert('Model deleted successfully!');

                        // Reload the page to show the updated table
                        window.location.reload();
                    } else {
                        $btn.prop('disabled', false).text('Delete');
                        alert('Delete failed: ' + (response.data || 'Unknown error'));
                    }
                },
                error: function() {
                    log('Delete failed');
                    $btn.prop('disabled', false).text('Delete');
                    alert('Delete failed. Please check your connection and try again.');
                }
            });
        });
        
        log('Embedded model management initialized');
    }

    /**
     * Initialize the llama.cpp binary download button.
     */
    function initLlamaBinaryDownload() {
        const $btn = $('#wp-mcp-ai-download-binary');

        if ($btn.length === 0) {
            return;
        }

        const $container = $btn.closest('.wp-mcp-ai-embedded-model-management');
        const nonce = $container.data('nonce');
        const $status = $('#wp-mcp-ai-binary-download-status');

        $btn.on('click', function(e) {
            e.preventDefault();

            if (!confirm('This will download the llama.cpp runtime binary from GitHub (the download may take a few minutes depending on your connection speed) and install it to your server. Continue?')) {
                return;
            }

            $btn.prop('disabled', true).text('Downloading...');
            $status.show().html('<span class="dashicons dashicons-update dashicons-spin"></span> Downloading from GitHub...');

            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                timeout: 300000, // 5 minutes for binary download
                data: {
                    action: 'wp_mcp_ai_download_llama_binary',
                    nonce: nonce
                }
            }, {
                success: function(response) {
                    if (response.success) {
                        $status.html('<span class="dashicons dashicons-yes-alt" style="color:#46b450;"></span> Installed successfully. Reloading...');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        $btn.prop('disabled', false).text('Download llama.cpp Binary');
                        $status.html('<span class="dashicons dashicons-warning" style="color:#d63638;"></span> ' + (response.data || 'Download failed.'));
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text('Download llama.cpp Binary');
                    $status.html('<span class="dashicons dashicons-warning" style="color:#d63638;"></span> Request failed. Please try again or install manually.');
                }
            });
        });

        log('llama.cpp binary download button initialized');
    }

    function initLlamaReinstallButton() {
        const $btn = $('#wp-mcp-ai-reinstall-binary');

        if ($btn.length === 0) {
            return;
        }

        const $container = $btn.closest('.wp-mcp-ai-embedded-model-management');
        const nonce = $container.data('nonce');
        const $status = $('#wp-mcp-ai-binary-reinstall-status');

        $btn.on('click', function(e) {
            e.preventDefault();

            if (!confirm('This will re-download and re-install the llama.cpp runtime binary from GitHub, replacing the current installation. Shared libraries (e.g. libmtmd.so.0) will also be restored. Continue?')) {
                return;
            }

            $btn.prop('disabled', true).text('Re-installing...');
            $status.show().html('<span class="dashicons dashicons-update dashicons-spin"></span> Downloading from GitHub...');

            $.wpMcpAiAjax({
                url: wpMcpAiAdmin.ajaxUrl,
                type: 'POST',
                timeout: 300000, // 5 minutes for binary download
                data: {
                    action: 'wp_mcp_ai_download_llama_binary',
                    nonce: nonce
                }
            }, {
                success: function(response) {
                    if (response.success) {
                        $status.html('<span class="dashicons dashicons-yes-alt" style="color:#46b450;"></span> Re-installed successfully. Reloading...');
                        setTimeout(function() { window.location.reload(); }, 1500);
                    } else {
                        $btn.prop('disabled', false).text('Re-install llama.cpp Binary');
                        $status.html('<span class="dashicons dashicons-warning" style="color:#d63638;"></span> ' + (response.data || 'Re-install failed.'));
                    }
                },
                error: function() {
                    $btn.prop('disabled', false).text('Re-install llama.cpp Binary');
                    $status.html('<span class="dashicons dashicons-warning" style="color:#d63638;"></span> Request failed. Please try again or install manually.');
                }
            });
        });

        log('llama.cpp binary reinstall button initialized');
    }

})(jQuery);
