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




## Task 2: Kubernetes + Argo CD

Run these from the repository root (`cd Devops-Task`).

The same app and MySQL on a local kind cluster, written with Kustomize and deployed by Argo CD from this repository.

### Layout

- `task2/base/`: namespace, MySQL StatefulSet with a PVC, app Deployment (2 replicas) and Service, ConfigMap. Works on any cluster.
- `task2/overlays/sealed/`: `base` plus a SealedSecret with the DB credentials, encrypted for my cluster only.
- `task2/argocd/application.yaml`: the Argo CD Application.

### How it works

- App: Deployment with 2 replicas. Readiness probe on `/health.php`: a pod that cannot reach the database returns 503, is marked not Ready, and the Service stops sending it traffic.
- MySQL: StatefulSet with a PersistentVolumeClaim, so data survives pod restarts.
- Page text: comes from the ConfigMap `app-config` (`APP_MESSAGE`), not from the code.

### Requirements

Docker, `kubectl`, `kind`.

### Path A: quick start with `kubectl` (any cluster)

```bash
kind create cluster --name devops-task
docker build -t php-visit-counter:1.2 task1
kind load docker-image php-visit-counter:1.2 --name devops-task

kubectl apply -f task2/base/namespace.yaml
read -s -p "DB password: " DBPW; echo
read -s -p "Root password: " ROOTPW; echo
kubectl create secret generic mysql-credentials -n visit-counter \
  --from-literal=MYSQL_DATABASE=visits \
  --from-literal=MYSQL_USER=appuser \
  --from-literal=MYSQL_PASSWORD="$DBPW" \
  --from-literal=MYSQL_ROOT_PASSWORD="$ROOTPW"
unset DBPW ROOTPW

kubectl apply -k task2/base
kubectl get pods -n visit-counter -w
kubectl port-forward svc/app 8081:80 -n visit-counter    # http://localhost:8081
```

The image is built locally and loaded into kind, because there is no registry. The Secret is created by hand and is never stored in Git.

### Path B: GitOps with Argo CD

Argo CD pulls from GitHub, so use your own fork and change `repoURL` in `task2/argocd/application.yaml` to it.

1. Create the cluster and load the image (first three commands of Path A).
2. Install Argo CD: `kubectl create namespace argocd`, then `kubectl apply -n argocd --server-side -f https://raw.githubusercontent.com/argoproj/argo-cd/stable/manifests/install.yaml`.
3. Install the Sealed Secrets controller and `kubeseal` (I used v0.39.0):
```bash
kubectl apply -f https://github.com/bitnami/sealed-secrets/releases/download/v0.39.0/controller.yaml
kubectl rollout status deployment/sealed-secrets-controller -n kube-system
curl -OL "https://github.com/bitnami/sealed-secrets/releases/download/v0.39.0/kubeseal-0.39.0-linux-amd64.tar.gz"
tar -xvzf kubeseal-0.39.0-linux-amd64.tar.gz kubeseal
sudo install -m 755 kubeseal /usr/local/bin/kubeseal
```
Then create your own SealedSecret. My committed one only decrypts on my cluster, because the private key never leaves the cluster:
```bash
read -s -p "DB password: " DBPW; echo
read -s -p "Root password: " ROOTPW; echo
kubectl create secret generic mysql-credentials -n visit-counter --dry-run=client -o yaml \
  --from-literal=MYSQL_DATABASE=visits --from-literal=MYSQL_USER=appuser \
  --from-literal=MYSQL_PASSWORD="$DBPW" --from-literal=MYSQL_ROOT_PASSWORD="$ROOTPW" \
  | kubeseal --format yaml > task2/overlays/sealed/mysql-sealedsecret.yaml
unset DBPW ROOTPW
```
Commit and push the new file to your fork.
4. `kubectl apply -f task2/argocd/application.yaml`. This is the only manual apply. After it, everything comes from Git.

Argo CD UI: `kubectl port-forward svc/argocd-server -n argocd 8443:443`, then https://localhost:8443 (user `admin`).

Initial admin password (do not commit or share it, and change it after the first login):
```bash
kubectl -n argocd get secret argocd-initial-admin-secret -o jsonpath='{.data.password}' | base64 -d; echo
```
### Screenshot

![Argo CD Synced and Healthy](task2/docs/argocd-synced.png)



### GitOps proof

I changed `APP_MESSAGE` in `app-configmap.yaml`, committed and pushed. Argo CD synced the new revision without `kubectl apply`. The pods needed `kubectl rollout restart`, because env vars are read only at pod start.

### Break tests

**1. Delete one app pod**
- Did: `kubectl delete pod <app pod> -n visit-counter`
- Saw:  A new pod with a new name appeared within seconds, the page stayed up.
- Why: The ReplicaSet keeps 2 replicas, the other pod kept serving, the new one gets traffic once its readiness probe passes.

**2. Stop MySQL**
- Did: `kubectl scale statefulset mysql --replicas=0 -n visit-counter`
- Saw: The app pods went `0/1` but stayed `Running` with `RESTARTS 0`. After scaling MySQL back to 1, it became `1/1` in about 12 seconds and the app pods returned to `1/1` on their own. The counter was 11 before and 11 after (read with `mysql` inside the pod, because loading the page would increment it).
- Why: `health.php` returns 503 when the database is unreachable, so the readiness probe fails and the Service stops sending traffic to those pods. There is no liveness probe, so nothing restarts them, and they rejoin by themselves once   MySQL is back. The data survived because it is stored on the PVC, not in the pod.
- Note: this test was run before Argo CD was installed. With Argo CD, `selfHeal` reverts a manual scale within seconds. To keep MySQL down, change `replicas` in Git or pause auto-sync.

**3. Change the replica count by hand**
- Did: `kubectl scale deployment app --replicas=4 -n visit-counter`
- Saw:  Without Argo CD, 4 pods stayed until I changed it back. With Argo CD, the extra pods were terminated within seconds.
- Why: Git says 2; selfHeal reverts manual changes, to change it you must edit Git.

### Secrets (bonus)

The SealedSecret is encrypted with the controller's public key, so it is safe in a public repo; the controller decrypts it in the cluster and creates the normal Secret. The private key stays in the cluster so it can't be reached.

### Limitations

- The image is built locally and loaded into kind (no registry, no CI).
- The SealedSecret only decrypts on my cluster. If the cluster is deleted, the key is lost unless backed up (which i did).
- Argo CD checks Git about every 3 minutes (no webhook).
- A ConfigMap change needs a pod restart to show.
