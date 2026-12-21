# Builds and pushes the BeatStream release images: <namespace>/beatstream ("prod" target of the Dockerfile, nginx +
# PHP-FPM with the application) and <namespace>/beatstream-analyzer (docker/analyzer, amd64 only):
#
#   docker login
#   VERSION=1.0.0 docker buildx bake --push                       # multi-arch build, tags 1.0.0 and latest
#   VERSION=1.0.0 PLATFORMS=linux/amd64 docker buildx bake --load # local test build only
#
# On Windows PowerShell set the variables first:  $env:VERSION = "1.0.0"; docker buildx bake --push
# (The targets are not called "php"/"nginx"/"analyzer" on purpose: bake also reads compose.yaml and would merge services
# with the same name into it.)

variable "NAMESPACE" {
  # Docker Hub user or organisation
  default = "r4zxrn3t"
}

variable "VERSION" {
  # "dev" builds are only tagged "dev", every other version is also tagged "latest"
  default = "dev"
}

variable "PHP_VERSION" {
  default = "8.6"
}

variable "PLATFORMS" {
  default = "linux/amd64,linux/arm64"
}

group "default" {
  targets = ["release", "release-analyzer"]
}

target "release" {
  context    = "."
  dockerfile = "Dockerfile"
  target     = "prod"
  platforms  = split(",", PLATFORMS)
  args = {
    PHP_VERSION = PHP_VERSION
    VERSION     = VERSION
  }
  tags = VERSION == "dev" ? ["${NAMESPACE}/beatstream:dev"] : ["${NAMESPACE}/beatstream:${VERSION}", "${NAMESPACE}/beatstream:latest"]
}

# Audio analysis for the recommendations (docker/analyzer). amd64 only: Essentia has no arm64 builds.
target "release-analyzer" {
  context    = "docker/analyzer"
  dockerfile = "Dockerfile"
  platforms  = ["linux/amd64"]
  args = {
    VERSION = VERSION
  }
  tags = VERSION == "dev" ? ["${NAMESPACE}/beatstream-analyzer:dev"] : ["${NAMESPACE}/beatstream-analyzer:${VERSION}", "${NAMESPACE}/beatstream-analyzer:latest"]
}
