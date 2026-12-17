# Deployment

This application deploys to AWS Lambda through [Laravel Vapor](https://vapor.laravel.com).

`vapor.yml`, `production.Dockerfile` and `staging.Dockerfile` are all listed in
`.gitignore`, so **none of the deployment configuration is tracked in this
repository**. The parts that are not obvious are recorded here so a new machine,
or a second person deploying, does not have to rediscover them.

## Container runtime

Both environments use `runtime: docker`, which is Lambda's **x86_64** runtime
(`docker-arm` is the arm64 one). The Dockerfiles are two lines each:

```dockerfile
FROM laravelphp/vapor:php85

COPY . /var/task
```

`laravelphp/vapor:php85` is published for `linux/amd64` only.

## Required build options

Every environment in `vapor.yml` needs this block:

```yaml
docker-build-options:
    - platform=linux/amd64
    - provenance=false
```

Without it the deploy fails when Lambda is handed the image:

```
AWS: The image manifest, config or layer media type for the source image
<account>.dkr.ecr.<region>.amazonaws.com/<repo>:<tag> is not supported.
InvalidParameterValueException
```

Two independent Docker defaults cause that, and both options are needed:

- **`provenance=false`** — BuildKit attaches a provenance attestation by default.
  An attestation can only be carried by an image *index*, so the push becomes an
  `application/vnd.oci.image.index.v1+json` holding two manifests: the image, and
  the attestation under platform `unknown/unknown`. Lambda accepts OCI v1.0.0+,
  but its docs state it "does not support functions that use multi-architecture
  container images" — so the index is rejected, whatever is inside it.
- **`platform=linux/amd64`** — without it buildx targets the host architecture.
  On Apple Silicon that is `linux/arm64`, which both warns
  `InvalidBaseImagePlatform: Base image laravelphp/vapor:php85 was pulled with
  platform "linux/amd64", expected "linux/arm64"` and stamps the index entry
  `arm64`, the wrong architecture for the x86_64 runtime.

With both set, the build exports one manifest and no attestation:

```
#8 exporting manifest sha256:... done
#8 exporting config sha256:... done
```

This costs nothing at build time. The Dockerfiles contain no `RUN` steps, and
`composer install` / `npm run build` run on the host before the image is built,
so nothing is emulated.

### Checking what was pushed

```bash
aws ecr describe-images --repository-name <repo> --region <region> \
  --query 'sort_by(imageDetails,&imagePushedAt)[-1].imageManifestMediaType'
```

`application/vnd.oci.image.manifest.v1+json` is a single image and will deploy.
`application/vnd.oci.image.index.v1+json` is an index and will be rejected.

## Migrations

`staging` runs `php artisan migrate` as a deploy hook. `production` has no deploy
hook, so migrations there are a deliberate, separate step — check
`vapor command production --command="migrate:status"` after a deploy that adds one.

## Queues

Drain the queue before a framework upgrade: jobs serialized by the old framework
are unserialized by the new one.

## Making this file unnecessary

`vapor.yml` holds no credentials — secrets live in the environment and are read
with `vapor env:pull`. Dropping the three entries from `.gitignore` and committing
the files would put the whole deployment configuration under version control and
make this document redundant. That is the repository owner's call, since the file
does carry the Vapor project id, the domains, and bucket and database names.
