// A stand-in for the Paymish API. GET /_set/<reference>/<status>/<amount> decides what verify says.
import http from "node:http";

const payments = new Map();
const started = [];
http
  .createServer((req, res) => {
    let body = "";
    req.on("data", (chunk) => (body += chunk));
    req.on("end", () => {
      const send = (status, data) => {
        res.writeHead(status, { "Content-Type": "application/json" });
        res.end(JSON.stringify(data));
      };
      const path = req.url.split("/").filter(Boolean);
      if (path[0] === "_set") {
        payments.set(path[1], { status: path[2], amount: path[3] });
        return send(200, {});
      }
      if (path[0] === "_started") return send(200, started);
      if (req.headers.authorization !== "Bearer sk_test_abc") return send(401, { error: "Invalid API key" });
      if (req.url.endsWith("/transaction-initialize")) {
        const payment = JSON.parse(body);
        started.push(payment);
        if (payment.email.startsWith("fail")) return send(500, { error: "Something broke" });
        payments.set(payment.reference, { status: "pending" });
        return send(200, {
          data: { authorization_url: `https://dashboard.paymish.com/checkout/test-${payment.reference}`, access_code: "x", reference: payment.reference },
        });
      }
      const payment = payments.get(path.at(-1));
      if (path.at(-1).endsWith("dead")) return send(500, { error: "Down" });
      return payment ? send(200, { data: { reference: path.at(-1), ...payment } }) : send(404, { error: "Not found" });
    });
  })
  .listen(8080);
