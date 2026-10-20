pipeline {
    agent any

    options {
        // Un seul build à la fois : ils partagent les mêmes conteneurs Docker et la même base.
        disableConcurrentBuilds()
    }

    triggers {
        // Vérifie GitHub toutes les 5 minutes et lance un build s'il y a de nouveaux commits.
        pollSCM('H/5 * * * *')
    }

    environment {
        // Nom de projet Docker propre à Jenkins : ne touche jamais aux conteneurs de développement.
        COMPOSE_PROJECT_NAME = 'jenkins-medlink'
        // Port Postgres différent de celui du dev, au cas où les deux tournent en même temps.
        FORWARD_DB_PORT = '54320'
        // Les conteneurs tournent avec l'utilisateur jenkins, pour pouvoir écrire dans son dossier de travail.
        UID = sh(script: 'id -u', returnStdout: true).trim()
        GID = sh(script: 'id -g', returnStdout: true).trim()
    }

    stages {
        stage('Préparation') {
            steps {
                sh 'cp .env.example .env'
                sh 'docker compose build app'
                sh 'docker compose up -d --wait pgsql'
            }
        }
        stage('Dépendances') {
            steps {
                sh 'docker compose run --rm --no-deps app composer install --no-interaction --no-progress'
                sh 'docker compose run --rm --no-deps app php artisan key:generate'
            }
        }
        stage('Qualité du code') {
            steps {
                // Pint : le code respecte le style du projet (ne modifie rien, signale seulement).
                sh 'docker compose run --rm --no-deps app vendor/bin/pint --test'
                // PHPStan : analyse statique, trouve des erreurs sans exécuter le code.
                sh 'docker compose run --rm --no-deps app vendor/bin/phpstan analyse --no-progress --memory-limit=1G'
            }
        }
        stage('Tests') {
            steps {
                sh 'mkdir -p build'
                sh 'docker compose run --rm --no-deps app php artisan test --colors=never --log-junit build/junit.xml'
            }
        }
    }

    post {
        always {
            junit allowEmptyResults: true, testResults: 'build/junit.xml'
            sh 'docker compose down -v'
        }
    }
}