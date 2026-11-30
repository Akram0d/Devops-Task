# Devops-Task


Tested on Linux Mint (the task mentions a Mac; the commands are the same).

## Repository layout

- `task1/` PHP app, Dockerfile and Docker Compose setup
- `task2/base/` Kustomize manifests for Kubernetes
- `task2/argocd/` Argo CD Application
- `task2/docs/` screenshots

## Task 1: PHP app with MySQL in Docker Compose

A small PHP app that shows the container's hostname, a visit counter stored in MySQL, and a health endpoint (`/health.php`) that returns 200 when the database is reachable and 503 when it is not.

### Requirements

Docker with the Compose plugin.

### Run it from a fresh clone

```bash
git clone https://github.com/Akram0d/Devops-Task.git
cd Devops-Task/task1
cp .env.example .env
nano .env                       # choose your own passwords
docker compose up -d --build
```

- App: http://localhost:8080
- Health: http://localhost:8080/health.php
- Stop and keep data: `docker compose down`
- Stop and delete data: `docker compose down -v`

Credentials are read from `.env`, which is listed in `.gitignore` and is not in the repository. `.env.example` shows which variables are needed.

### Answers

**1. What is the difference between an image and a container?**
An image is a read-only template built from a Dockerfile with `docker build`, container is a running instance created from an image, for example by `docker run` or Compose.

**2. When is the counter lost, and why?**
It is lost when the volume is deleted using `docker compose down -v`,or `docker volume prune`, because it's separated from the container.

**3. A password was pushed to Git by mistake. What do you do?**
That actually happened to me while doing the task, first i changed the password, then i stoped tracking the file using git rm --cached and added it to `.gitignore`, and then i removed it from commit history with `git filter-repo --invert-paths --path <file>` , and finally a force push, because deleting it in a new commit leaves it in old commits.

### Troubleshooting

- `permission denied ... docker.sock`: your user is not in the `docker` group yet. Run `sudo usermod -aG docker $USER`, then log out and back in.
- Password changed in `.env` but the app can't connect: MySQL only applies passwords when it initializes an empty volume. Run `docker compose down -v` first (this deletes the data).
- Port 8080 already in use: stop the other process or change the host port in `compose.yaml`.
- Two clones in folders with the same name share the same volume. Use `docker compose -p <name> ...` to separate them.
- Run `git` and `kubectl` from the repo root, because paths are relative to the current folder.
