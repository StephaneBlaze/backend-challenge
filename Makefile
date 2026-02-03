down:
	docker-compose -f docker-compose.dev.yml down
	
up:
	docker-compose -f docker-compose.dev.yml up -d --build
	

test-message: ## test avec un pays valide (France)	
	@echo "Test avec la valeur du pays=France"
	docker exec -i rabbitmq rabbitmqadmin publish message --non-interactive --exchange amq.default --routing-key input --payload "{\"value\":\"France\"}"
	@echo "Voir les logs: make logs-output"

test-message-capital: ## test directement avec une capitale (Paris)	
	@echo "Test avec la capitale Paris"
	docker exec -i rabbitmq rabbitmqadmin publish message --non-interactive --exchange amq.default --routing-key input --payload "{\"value\":\"Paris\"}"
	@echo "Voir les logs: make logs-output"

test-invalid: ## Envoie un message de test invalide, ni capitale et ni pays, et valeur non Latin
	@echo "Test avec une valeur qui n'est ni un pays ni une capitale"
	docker exec -i rabbitmq rabbitmqadmin publish message --non-interactive --exchange amq.default --routing-key input --payload "{\"value\":\"Strasbourg\"}"
	@echo "Voir les logs: make logs-country"
	
	
test-nonlatin:
	@echo "Test avec une valeur non Latin"
	docker exec -i rabbitmq rabbitmqadmin publish message --non-interactive --exchange amq.default --routing-key input --payload "{\"value\":\"日本\"}"
	@echo "Voir les logs: make logs-country"

logs-input: ## Logs du input-worker
	@docker logs input_worker --tail 10

logs-country: ## Logs du country-worker
	@docker logs country_worker --tail 10

logs-capital: ## Logs du capital-worker
	@docker logs capital_worker --tail 10

logs-weather: ## Logs du weather-worker
	@docker logs weather_worker --tail 10

logs-output: ## Logs du output-worker
	@docker logs output_worker --tail 10
	

test-api: ## Test de l'API météo
	@echo "Test de l'API météo..."
	@curl -s http://localhost:8080/api/weather/Paris 
	@echo "health"
	@curl -s http://localhost:8080/health

status: ## Affiche le statut des services
	docker-compose -f docker-compose.dev.yml ps