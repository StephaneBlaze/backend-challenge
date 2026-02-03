# Documentation

# Backend Challenge - Implementation

## Vue d'ensemble

Implémentation d'un système de workers distribués avec RabbitMQ pour le traitement de données géographiques et météorologiques.

## Structure du projet

```
backend-challenge/
├── modules/
│   ├── input-worker/                      (nouveau)
│   │   ├── src/
│   │   │   ├── healthcheck.php
│   │   │   ├── index.php
│   │   │   ├── MessageHandler.php
│   │   │   └── MessageHandlerException.php
│   │   ├── Dockerfile
│   │   ├── composer.json
│   │
│   ├── country-worker/                    (modifié)
│   │   ├── src/
│   │   │   ├── healthcheck.php
│   │   │   ├── index.php
│   │   │   ├── MessageHandler.php         (modifié - gère pays ET capitale)
│   │   │   └── MessageHandlerException.php
│   │   ├── Dockerfile
│   │   ├── composer.json
│   │
│   ├── capital-worker/                 
│   │   ├── src/
│   │   │   ├── healthcheck.php
│   │   │   ├── index.php
│   │   │   ├── MessageHandler.php         (modifié - envoie message dans la file capitals_processed)
│   │   │   └── MessageHandlerException.php
│   │   ├── Dockerfile
│   │   ├── composer.json
│   │
│   ├── weather-worker/                    (nouveau)
│   │   ├── src/
│   │   │   ├── healthcheck.php
│   │   │   ├── index.php
│   │   │   ├── MessageHandler.php
│   │   │   └── MessageHandlerException.php
│   │   ├── Dockerfile
│   │   ├── composer.json
│   │
│   ├── output-worker/                     (nouveau)
│   │   ├── src/
│   │   │   ├── healthcheck.php
│   │   │   ├── index.php
│   │   │   └── MessageHandler.php
│   │   ├── Dockerfile
│   │   ├── composer.json
│   │
│   └── api-weather/                       (nouveau)
        ├── src/
        │   ├── Controllers/
        |   |   ├── WeatherController.php
        │   ├── Services/
        |   |   ├── WeatherGenerator.php
        │   └── index.php
        ├── tests/
        |   |   ├── WeatherGeneratorTest.php
        ├── Dockerfile
        └── composer.json
├── packages/
│   └── rabbitmq/
│       └── src/
│           └── RabbitMqPublisher.php      (modifié)
├── .env.dev                               (nouveau)
├── docker-compose.dev.yml                 (modifié)   
├── Makefile                               (modifié)
├── README.md                              (modifié)
└── .gitignore
```

## Architecture

### API METEO

Retourne des données météo aléatoires une ville donnée en paramètre en respectant ces contraintes:
- **Conditions météo possibles** : `sunny`, `cloudy`, `rainy`, `snowy`, `stormy`
- **Température** : entre -10°C et 35°C
- **Humidité** : entre 20% et 90%
- **Vitesse du vent** : entre 0 et 50 km/h

## Endpoints

- **GET /health**: Retourne l’état du service.

Réponse :
```json
{ "status": "ok" }
```

- **GET /api/weather/{city}**: Retourne une météo aléatoire pour la ville {city}.

Réponse :
```json
{
  "city": "Paris",
  "temperature": 2,
  "condition": "cloudy",
  "humidity": 71,
  "wind_speed": 39,
  "timestamp": "2026-01-28T21:08:51Z"
}
```
## Implémentation

- index.php : point d'entrée pour les endpoints
- src/Controllers/WeatherController.php : classe qui met en forme le json contenant les données reçues du service WeatherGenerator
- src/Services/WeatherGenerator.php : classe qui génère les données météo aléatoires

## Lancement

Le service est exécuté via Docker (inclus dans docker-compose.dev.yml).

Une fois démarré, l’API est accessible :

- depuis la machine hôte : http://localhost:8080
- depuis les autres containers : http://api-weather:8080

**Exemple de test** :

```bash
make test-api
```
"Test de l'API météo..."
{"city":"Paris","temperature":-1,"condition":"cloudy","humidity":30,"wind_speed":22,"timestamp":"2026-02-02T16:28:37Z"}
"health"
{"status":"ok"}

### Workers



1. **input-worker** - Point d'entrée du système

Queue d'entrée : `input`
Queue de sortie : `countries`

2. **country-worker** - Récupération de capitale via API restcountries (modifié)

Queue d'entrée : `countries`
Queue de sortie : `capitals`

3. **capital-worker** - Traitement intermédiaire (modifié)

Queue d'entrée : `capitals`
Queue de sortie : `capitals_processed`

4. **weather-worker** - Enrichissement avec données météo via API api-weather

Queue d'entrée : `capitals_processed`
Queue de sortie : `weather_results`

5. **output-worker** - Affichage des résultats

Queue d'entrée : `weather_results`
Sortie : logs final contenant l'ensemble des données

### Flux de messages

```
Input → countries → Country → capitals → Capital → capitals_processed → Weather → weather_results → Output->Logs
```

## Choix techniques

### 1. Queue intermédiaire `capitals_processed`

**Problème identifié** : Le README suggère que capital-worker et weather-worker partagent la même queue d'entrée `capitals` avec un flag `processed: true` pour différencier les messages, ce que je trouvais un peu étrange et pas optimisé

**Solution retenue** : Queue dédiée `capitals_processed` en sortie de **capital-worker** et en entrée de **weather-worker**

**Justification** :
- Séparation claire : chaque worker a sa propre queue d'entrée
- Pas de validation complexe sur flag
- Pas de rejets de messages → logs propres


### 2. Country-worker gère pays ET capitale

**Contexte** : L'API restcountries propose deux endpoints :
- `/name/{country}` pour rechercher par pays
- `/capital/{capital}` pour rechercher par capitale

**Justification** :
- Simple et efficace
- Pas besoin de DLX ni de fallback-worker (cas développé initialement pour gérer le cas où la publication du contry-worker échoue si la valeur en input n'est pas un pays)

**Alternative considérée** : Dead Letter Exchange (DLX) avec un nouveau worker fallback-worker
- Avantages : séparation des responsabilités
- Inconvénients : configuration RabbitMQ à faire manuellement via l'interface (pas réussi faire marcher en ligne de commande)


## Modifications apportées

### Code existant modifié

**modules/country-worker/MessageHandler.php**
- Ajout de `tryAsCountry()` : tentative de recherche comme pays
- Ajout de `tryAsCapital()` : tentative de recherche comme capitale
- Modification de `consume()` : gère les deux cas


**modules/capital-worker**
- Publication vers `capitals_processed` au lieu de simple logging
- Ajout du flag `processed: true` dans le message (mais non traité par la suite)

**RabbitMqPublisher**
- modification de la méthode publish pour éviter les boucles infinies (utilisation de l'exchange par défaut au lieu de 'router' qui bind toutes les queues)

### Code ajouté

- **input-worker** : Validation et routage vers `countries`
- **weather-worker** : Appel API météo et enrichissement des données
- **output-worker** : Affichage final des résultats

## Installation

### Prérequis

- Docker Desktop
- Docker Compose
- Make

### Démarrage

à la racine du projet créer le fichier .env.dev contenant les variables d'executions pour RABBITMQ:

**.env.dev**
```properties
RABBITMQ_HOST=localhost
RABBITMQ_PORT=5672
RABBITMQ_USER=guest
RABBITMQ_PASSWORD=guest

RABBITMQ_QUEUE_INPUT=input
RABBITMQ_QUEUE_COUNTRIES=countries
RABBITMQ_QUEUE_CAPITALS=capitals
RABBITMQ_QUEUE_CAPITALS_WEATHER=capitals_weather
RABBITMQ_QUEUE_WEATHER_RESULTS=weather_results
RABBITMQ_QUEUE_CAPITALS_PROCESSED=capitals_processed
WEATHER_API_BASE_URI=http://api-weather:8080/
```

Ensuite démarrer tous les services via:

```bash
make up
```
initialise et démarre tous les services : API météo, tous les workers

### TESTS

**Makefile** :

## Tests fonctionnels

### Scénario 1 : Pays valide

```bash
make test-message
```
**sortie**
"Test avec la valeur du pays=France"
docker exec -i rabbitmq rabbitmqadmin publish message --non-interactive --exchange amq.default --routing-key input --payload "{\"value\":\"France\"}"
Message published and routed successfully
"Voir les logs: make logs-output"

**Flux** : 
```
input → countries → country-worker (/name/France → 200) 
→ capitals → capital-worker → capitals_processed 
→ weather-worker → weather_results → output-worker
```

**Résultat visible dans les logs de tous les workers** :

- input_woker    : Message "{"country_name":"France"}" published on queue "countries"
- country_worker : Message "{"capital":"Paris","country":"France"}" published on queue "capitals"
- capital_worker : Message "{"capital":"Paris","country":"France","processed":true}" published on queue "capitals_processed"
- weather_worker : Message "{"capital":"Paris","country":"France","weather":{"city":"Paris","temperature":-9,"condition":"rainy","humidity":36,"wind_speed":2,"timestamp":"2026-02-02T17:23:04Z"}}" published on queue "weather_results"
- output-woker   : FINAL RESULT: {"capital":"Paris","country":"France","weather":{"city":"Paris","temperature":-9,"condition":"rainy","humidity":36,"wind_speed":2,"timestamp":"2026-02-02T17:23:04Z"}}

### Scénario 2 : Capitale (double appel API)

```bash
make test-message-capital
```

**Flux** : 
```
input → countries → country-worker:
  - /name/Paris → 404
  - /capital/Paris → 200
→ capitals → capital-worker → capitals_processed 
→ weather-worker → weather_results → output-worker
```

**Résultat visible dans les logs de tous les workers** :

- input_woker    : Message "{"country_name":"Paris"}" published on queue "countries"
- country_worker : Message "{"capital":"Paris","country":"France"}" published on queue "capitals"
- capital_worker : Message "{"capital":"Paris","country":"France","processed":true}" published on queue "capitals_processed"
- weather_worker : Message "{"capital":"Paris","country":"France","weather":{"city":"Paris","temperature":15,"condition":"cloudy","humidity":69,"wind_speed":4,"timestamp":"2026-02-02T17:47:46Z"}}" published on queue "weather_results"
- output-woker   : FINAL RESULT: {"capital":"Paris","country":"France","weather":{"city":"Paris","temperature":15,"condition":"cloudy","humidity":69,"wind_speed":4,"timestamp":"2026-02-02T17:47:46Z"}}


### Scénario 3 : Donnée invalide

```bash
make test-invalid
```

**Valeur** : "strasbourg"

**Résultat** : Message non validé par country-worker (ni pays ni capitale)

- input_worker  : Message "{"country_name":"Strasbourg"}" published on queue "countries" []
- country_worker: Value incorrecte, ni un pays ni une capitale: "strasbourg" []

```bash
make test-nonlatin
```
**Valeur** : "日本"

**Résultat** : Message rejeté par country-worker

- input_worker  : Message "{"country_name":"\u00e6\u2014\u00a5\u00e6\u0153\u00ac"}" published on queue "countries"
- country_worker: Message "{"country_name":"\u00e6\u2014\u00a5\u00e6\u0153\u00ac"}" rejected


## Commande utiles pour voir les logs des différents workers
```bash
logs-input: ## Logs du input-worker

logs-country: ## Logs du country-worker


logs-capital: ## Logs du capital-worker


logs-weather: ## Logs du weather-worker


logs-output: ## Logs du output-worker
```








