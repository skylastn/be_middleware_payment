-include .env

copyEnvLocal:
	cp ".env.local" ".env"

copyEnvDocker:
	cp ".env.docker" ".env"

copyEnvProd:
	cp ".env.production" ".env"

migrate:
	php artisan migrate

migrate-revert:
	php artisan migrate:reset

freshInstall:
	php artisan migrate:refresh
	make initSeeder

initSeeder: migrate
	php artisan db:seed --class=InitSeeder

deployProduction:
	make copyEnvProd
	make running

deployLocalDocker:
	make copyEnvDocker
	make running

deploy: cluster-up

deploy-legacy:
	# Legacy host php-fpm + throwaway asset build (replaced by Docker cluster in `deploy`).
	php artisan migrate --force
	php artisan db:seed --class=InitSeeder --force
	php artisan optimize:clear
	docker compose -f docker-compose-no-container.yml run --rm pos-build

run:
	make copyEnvLocal
	./run.sh

running:
	php artisan migrate --force
	chmod +x deploy.sh
	./deploy.sh
# 	docker compose down && docker compose build && docker compose up -d
# 	> docker-compose.log
# 	> deploy.log
# 	nohup ./deploy.sh > deploy.log 2>&1 &

cluster-up:
	chmod +x scripts/docker-run-cluster.sh
	./scripts/docker-run-cluster.sh

cluster-build:
	chmod +x scripts/docker-run-cluster.sh
	./scripts/docker-run-cluster.sh --build

cluster-down:
	chmod +x scripts/docker-stop-cluster.sh
	./scripts/docker-stop-cluster.sh

cluster-status:
	docker ps --filter "name=payment-" --format "table {{.Names}}\t{{.Status}}\t{{.Ports}}"

