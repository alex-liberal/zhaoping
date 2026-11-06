package cn.qujing.recruitment;

import org.junit.jupiter.api.Test;
import org.springframework.beans.factory.annotation.Autowired;
import org.springframework.boot.test.context.SpringBootTest;
import org.springframework.boot.test.web.client.TestRestTemplate;
import org.springframework.http.HttpStatus;
import org.springframework.http.ResponseEntity;

import static org.assertj.core.api.Assertions.assertThat;

@SpringBootTest(webEnvironment = SpringBootTest.WebEnvironment.RANDOM_PORT)
class RecruitmentApplicationTest {

    @Autowired
    private TestRestTemplate http;

    @Test
    void healthEndpointReportsUp() {
        // 随机端口由系统分配，测试可以和本地服务同时运行。通过 HTTP 请求验证真实的服务入口。
        ResponseEntity<String> response = http.getForEntity("/actuator/health", String.class);

        // 同时检查 HTTP 状态和健康状态，确保接口能供部署后的冒烟检查使用。
        assertThat(response.getStatusCode()).isEqualTo(HttpStatus.OK);
        assertThat(response.getBody()).contains("\"status\":\"UP\"");
    }

    @Test
    void demonstrationAssetsAreNotServedByBackend() {
        // 演示页使用虚构岗位。确认后端构建不会把它作为招聘入口或公开脚本发布。
        assertThat(http.getForEntity("/", String.class).getStatusCode()).isEqualTo(HttpStatus.NOT_FOUND);
        assertThat(http.getForEntity("/jobs.js", String.class).getStatusCode()).isEqualTo(HttpStatus.NOT_FOUND);
    }
}
