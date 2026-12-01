# Builds and pushes the BeatStream release image (<namespace>/beatstream, "prod" target of the Dockerfile:
# nginx + PHP-FPM with the application):
#
#   docker login
#   VERSION=1.0.0 docker buildx bake --push                       # multi-arch build, tags 1.0.0 and latest
#   VERSION=1.0.0 PLATFORMS=linux/amd64 docker buildx bake --load # local test build only
#
# On Windows PowerShell set the variables first:  $env:VERSION = "1.0.0"; docker buildx bake --push
# (The target is not called "php"/"nginx" on purpose: bake also reads compose.yaml and would merge services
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
  targets = ["release"]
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
